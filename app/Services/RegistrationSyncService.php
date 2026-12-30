<?php

namespace App\Services;

use App\Exceptions\MassDeletionGuardException;
use App\Exceptions\RegistrationApiException;
use App\Exceptions\SyncAlreadyRunningException;
use App\Models\ClassModel;
use App\Models\Enrollment;
use App\Models\IntegrationSyncState;
use App\Models\Student;
use App\Models\Subject;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Pulls class allocations from student-registration and reconciles the local
 * students + enrollments to match. Registration is the source of truth: for
 * each changed child, the student row is upserted and each subject's enrollment
 * is moved to the allocated class (dropping any other enrollment for that
 * subject). Idempotent — running it repeatedly converges to the same state.
 */
class RegistrationSyncService
{
    public function __construct(private RegistrationClient $client) {}

    /**
     * Pull allocations and reconcile. With $dryRun the exact same work runs
     * inside a transaction that is rolled back at the end: the returned
     * enrolled/moved/removed/warnings counts are what a real run *would* do, but
     * nothing is persisted and the sync state is left untouched.
     *
     * A run that would unenrol more than `integration.max_delete_percent` of the
     * enrolled students is refused (nothing saved) unless $force is true. The
     * yearly roll-over needs $force once (`registration:sync --force`).
     *
     * Only one sync runs at a time (cron and the admin button share a lock).
     *
     * @return array{received:int, enrolled:int, moved:int, removed:int, warnings:array<int,string>, last_synced_at: mixed, dry_run: bool}
     *
     * @throws RegistrationApiException
     * @throws MassDeletionGuardException
     * @throws SyncAlreadyRunningException
     */
    public function sync(bool $dryRun = false, bool $force = false): array
    {
        $lock = Cache::lock('registration-sync', 300);

        if (! $lock->get()) {
            throw new SyncAlreadyRunningException('A registration sync is already running. Try again in a minute.');
        }

        try {
            return $this->runSync($dryRun, $force);
        } finally {
            $lock->release();
        }
    }

    private function runSync(bool $dryRun, bool $force): array
    {
        $state = IntegrationSyncState::current();
        $since = optional($state->last_synced_at)->toDateTimeString();

        $payload = $this->client->changes($since);

        $warnings = [];
        $payload = $this->sanitise($payload, $warnings);

        if (! $force) {
            $this->assertDeletionIsSafe($payload['removed']);
        }

        $dhammaSubject = Subject::where('name', config('integration.subject_for_dhamma'))->first();
        $sinhalaSubject = Subject::where('name', config('integration.subject_for_sinhala'))->first();

        $enrolled = 0;
        $moved = 0;
        $removed = 0;

        // One outer transaction so a dry run can roll the whole thing back. The
        // per-student transactions below become savepoints, preserving the same
        // per-student atomicity a real run has.
        DB::beginTransaction();
        try {
            foreach ($payload['students'] as $child) {
                DB::transaction(function () use ($child, $dhammaSubject, $sinhalaSubject, &$enrolled, &$moved, &$warnings) {
                    $student = Student::updateOrCreate(
                        ['student_number' => (string) $child['student_number']],
                        [
                            'first_name' => $child['first_name'] ?? '',
                            'last_name' => $child['last_name'] ?? '',
                        ],
                    );

                    foreach ([
                        [$dhammaSubject, config('integration.subject_for_dhamma'), $child['allocated_dhamma_class'] ?? null],
                        [$sinhalaSubject, config('integration.subject_for_sinhala'), $child['allocated_sinhala_class'] ?? null],
                    ] as [$subject, $subjectName, $className]) {
                        $result = $this->reconcile($student, $subject, $subjectName, $className, $warnings);
                        $enrolled += $result['enrolled'];
                        $moved += $result['moved'];
                    }
                });
            }

            // Students no longer in the paid roster: drop their enrollments so
            // they fall off the class lists. The student row and their
            // attendance/book-distribution history are kept (deleting a student
            // would cascade and destroy that history); a re-paid student is
            // simply re-enrolled by the students loop above on a later sync.
            foreach ($payload['removed'] as $studentNumber) {
                DB::transaction(function () use ($studentNumber, &$removed) {
                    $deleted = Enrollment::where('student_number', (string) $studentNumber)->delete();
                    if ($deleted > 0) {
                        $removed++;
                    }
                });
            }

            $state->update([
                'last_synced_at' => $payload['last_changed_at'] ?: $state->last_synced_at,
                'last_checked_at' => now(),
                'last_count' => $payload['count'],
            ]);

            if ($dryRun) {
                DB::rollBack();
            } else {
                DB::commit();
            }
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        // An audit line for every run, so the cron job is traceable in
        // laravel.log even when nothing changed. Counts only — no names/PII;
        // any warnings carry student_number, consistent with the model logs.
        Log::info('Registration sync '.($dryRun ? '(dry run) completed' : 'completed'), [
            'received' => count($payload['students']),
            'enrolled' => $enrolled,
            'moved' => $moved,
            'removed' => $removed,
            'warnings' => $warnings,
        ]);

        return [
            'received' => count($payload['students']),
            'enrolled' => $enrolled,
            'moved' => $moved,
            'removed' => $removed,
            'warnings' => $warnings,
            'last_synced_at' => $dryRun ? $state->getOriginal('last_synced_at') : $state->fresh()->last_synced_at,
            'dry_run' => $dryRun,
        ];
    }

    /**
     * Refuse a run that would unenrol a large share of the enrolled students.
     * "Large" = more than the configured percentage AND more than the minimum
     * count, so a handful of withdrawals at a small school never trips it.
     *
     * @param  array<int, string>  $removed
     *
     * @throws MassDeletionGuardException
     */
    private function assertDeletionIsSafe(array $removed): void
    {
        $percent = (int) config('integration.max_delete_percent', 25);

        // 100 or more disables the guard.
        if ($percent >= 100 || $removed === []) {
            return;
        }

        $total = Enrollment::distinct()->count('student_number');
        if ($total === 0) {
            return;
        }

        $wouldRemove = Enrollment::whereIn('student_number', $removed)->distinct()->count('student_number');
        $minimum = (int) config('integration.max_delete_minimum', 5);

        if ($wouldRemove <= $minimum || $wouldRemove / $total * 100 <= $percent) {
            return;
        }

        $message = sprintf(
            'Sync blocked: it would unenrol %d of %d enrolled students (over the %d%% safety limit). Nothing was saved. '.
            'If this is the yearly roll-over, run once: php-8.4 artisan registration:sync --force',
            $wouldRemove,
            $total,
            $percent,
        );
        Log::error($message);

        throw new MassDeletionGuardException($message);
    }

    /**
     * Check the shape of what the registration app sent. A wrong top-level shape
     * is an API error; a single bad record is skipped with a warning so one
     * malformed child can't stop everyone else syncing.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<int, string>  $warnings
     * @return array{last_changed_at: ?string, count: int, students: array<int, array<string, mixed>>, removed: array<int, string>}
     *
     * @throws RegistrationApiException
     */
    private function sanitise(array $payload, array &$warnings): array
    {
        if (! is_array($payload['students'] ?? null) || ! is_array($payload['removed'] ?? null)) {
            throw new RegistrationApiException('The registration app sent an unexpected response (students/removed are not lists).');
        }

        $students = [];
        foreach ($payload['students'] as $i => $child) {
            $number = is_array($child) ? ($child['student_number'] ?? null) : null;
            $valid = is_array($child)
                && (is_string($number) || is_int($number))
                && preg_match('/^[A-Za-z0-9_-]{1,64}$/', (string) $number) === 1;

            foreach (['first_name', 'last_name'] as $field) {
                if ($valid && array_key_exists($field, $child) && $child[$field] !== null
                    && (! is_string($child[$field]) || mb_strlen($child[$field]) > 255)) {
                    $valid = false;
                }
            }
            foreach (['allocated_dhamma_class', 'allocated_sinhala_class'] as $field) {
                if ($valid && array_key_exists($field, $child) && $child[$field] !== null
                    && (! is_string($child[$field]) || mb_strlen($child[$field]) > 255)) {
                    $valid = false;
                }
            }

            if (! $valid) {
                $warnings[] = "Skipped a malformed student record (position {$i}).";

                continue;
            }

            $students[] = $child;
        }

        $removed = [];
        foreach ($payload['removed'] as $i => $number) {
            if ((is_string($number) || is_int($number)) && preg_match('/^[A-Za-z0-9_-]{1,64}$/', (string) $number) === 1) {
                $removed[] = (string) $number;
            } else {
                $warnings[] = "Skipped a malformed removed entry (position {$i}).";
            }
        }

        $lastChanged = $payload['last_changed_at'] ?? null;
        if (! is_string($lastChanged) || strtotime($lastChanged) === false) {
            if ($lastChanged !== null && $lastChanged !== '') {
                $warnings[] = 'Ignored an unreadable last_changed_at value.';
            }
            $lastChanged = null;
        }

        return [
            'last_changed_at' => $lastChanged,
            'count' => (int) ($payload['count'] ?? 0),
            'students' => $students,
            'removed' => $removed,
        ];
    }

    /**
     * Ensure the student's enrollment for one subject is exactly the allocated
     * class, moving them if it changed. A null/blank allocation is left alone
     * (it means "not allocated", not "remove"). Missing subject/class is skipped
     * with a warning, never destructively.
     *
     * @return array{enrolled:int, moved:int}
     */
    private function reconcile(Student $student, ?Subject $subject, string $subjectName, ?string $className, array &$warnings): array
    {
        $result = ['enrolled' => 0, 'moved' => 0];

        if ($className === null || $className === '') {
            return $result;
        }

        if (! $subject) {
            $warnings[] = "Subject \"{$subjectName}\" isn't set up here — skipped student {$student->student_number}.";

            return $result;
        }

        $class = ClassModel::where('name', $className)->first();
        if (! $class) {
            $warnings[] = "Class \"{$className}\" isn't set up here — skipped student {$student->student_number} ({$subjectName}).";

            return $result;
        }

        $existing = Enrollment::where('student_number', $student->student_number)
            ->where('subject_id', $subject->id)
            ->get();

        $alreadyCorrect = $existing->firstWhere('class_id', $class->id);
        $stale = $existing->where('class_id', '!=', $class->id);

        if ($stale->isNotEmpty()) {
            Enrollment::whereIn('id', $stale->pluck('id'))->delete();
            $result['moved'] = 1;
        }

        if (! $alreadyCorrect) {
            Enrollment::create([
                'student_number' => $student->student_number,
                'subject_id' => $subject->id,
                'class_id' => $class->id,
            ]);
            if ($result['moved'] === 0) {
                $result['enrolled'] = 1;
            }
        }

        return $result;
    }
}
