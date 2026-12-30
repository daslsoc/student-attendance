<?php

namespace Tests\Feature;

use App\Console\Commands\RegistrationSync;
use App\Exceptions\MassDeletionGuardException;
use App\Exceptions\RegistrationApiException;
use App\Exceptions\SyncAlreadyRunningException;
use App\Models\ClassModel;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\Subject;
use App\Services\RegistrationClient;
use App\Services\RegistrationSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * OPS-12 (P-04, P-05, P-06): the sync must not be able to wipe the rosters,
 * must survive malformed data, and must not run twice at once.
 */
class RegistrationSyncHardeningTest extends TestCase
{
    use RefreshDatabase;

    private Subject $buddhism;

    private ClassModel $class;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'integration.registration_url' => 'https://registration.test',
            'integration.registration_token' => 'shared-secret',
            'integration.subject_for_dhamma' => 'Buddhism',
            'integration.subject_for_sinhala' => 'Sinhala',
            'integration.max_delete_percent' => 25,
            'integration.max_delete_minimum' => 5,
        ]);
        $this->buddhism = Subject::factory()->create(['name' => 'Buddhism']);
        Subject::factory()->create(['name' => 'Sinhala']);
        $this->class = ClassModel::factory()->create(['name' => 'Class C']);
    }

    private function enrol(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            Student::create(['student_number' => (string) $i, 'first_name' => 'S', 'last_name' => (string) $i]);
            Enrollment::create(['student_number' => (string) $i, 'subject_id' => $this->buddhism->id, 'class_id' => $this->class->id]);
        }
    }

    private function fakePayload(array $payload): void
    {
        Http::fake(['https://registration.test/*' => Http::response($payload + [
            'last_changed_at' => '2026-06-28 10:00:00',
            'count' => 0,
            'students' => [],
            'removed' => [],
        ], 200)]);
    }

    public function test_a_run_removing_most_students_is_blocked_and_saves_nothing(): void
    {
        $this->enrol(20);
        $this->fakePayload(['removed' => array_map('strval', range(1, 15))]);
        Log::spy();

        try {
            app(RegistrationSyncService::class)->sync();
            $this->fail('Expected the guard to block the sync.');
        } catch (MassDeletionGuardException $e) {
            $this->assertStringContainsString('registration:sync --force', $e->getMessage());
        }

        $this->assertSame(20, Enrollment::count());
        Log::shouldHaveReceived('error')->once();
    }

    public function test_a_run_under_the_cap_is_allowed(): void
    {
        $this->enrol(20);
        $this->fakePayload(['removed' => ['1', '2', '3', '4', '5']]); // 25%, not over

        $result = app(RegistrationSyncService::class)->sync();

        $this->assertSame(5, $result['removed']);
        $this->assertSame(15, Enrollment::count());
    }

    public function test_a_small_number_of_removals_is_never_blocked(): void
    {
        $this->enrol(6);
        $this->fakePayload(['removed' => ['1', '2', '3', '4', '5']]); // 83% but only 5

        $result = app(RegistrationSyncService::class)->sync();

        $this->assertSame(5, $result['removed']);
    }

    public function test_force_allows_the_yearly_rollover(): void
    {
        $this->enrol(20);
        $this->fakePayload(['removed' => array_map('strval', range(1, 20))]);

        $result = app(RegistrationSyncService::class)->sync(false, true);

        $this->assertSame(20, $result['removed']);
        $this->assertSame(0, Enrollment::count());
    }

    public function test_the_command_exits_non_zero_when_blocked_and_zero_with_force(): void
    {
        $this->enrol(20);
        $this->fakePayload(['removed' => array_map('strval', range(1, 20))]);

        $this->artisan(RegistrationSync::class)->assertExitCode(1);
        $this->assertSame(20, Enrollment::count());

        $this->artisan(RegistrationSync::class, ['--force' => true])->assertExitCode(0);
        $this->assertSame(0, Enrollment::count());
    }

    public function test_the_sync_button_shows_a_clear_message_when_blocked(): void
    {
        $this->actingAsTeacher();
        $this->enrol(20);
        $this->fakePayload(['removed' => array_map('strval', range(1, 20))]);

        $this->post(route('integration.sync'))
            ->assertRedirect(route('integration.status'))
            ->assertSessionHasErrors();

        $this->assertStringContainsString('blocked', session('errors')->first());
        $this->assertSame(20, Enrollment::count());
    }

    public function test_a_malformed_record_is_skipped_with_a_warning(): void
    {
        $this->fakePayload([
            'students' => [
                ['first_name' => 'No', 'last_name' => 'Number'],
                'not-an-array',
                ['student_number' => ['x'], 'first_name' => 'Arr'],
                ['student_number' => '4321', 'first_name' => ['bad'], 'last_name' => 'P'],
                ['student_number' => '4322', 'first_name' => 'Good', 'last_name' => 'Child', 'allocated_dhamma_class' => 'Class C'],
            ],
            'removed' => [['nested'], null],
            'last_changed_at' => 'not a date',
        ]);

        $result = app(RegistrationSyncService::class)->sync();

        $this->assertDatabaseHas('students', ['student_number' => '4322']);
        $this->assertDatabaseMissing('students', ['student_number' => '4321']);
        $this->assertSame(1, Student::count());
        $this->assertGreaterThanOrEqual(6, count($result['warnings']));
    }

    public function test_a_payload_with_the_wrong_shape_is_an_api_error_not_a_type_error(): void
    {
        $this->fakePayload(['students' => 'oops']);

        $this->expectException(RegistrationApiException::class);
        app(RegistrationSyncService::class)->sync();
    }

    public function test_a_second_sync_while_one_is_running_reports_already_running(): void
    {
        $this->fakePayload([]);
        $lock = Cache::lock('registration-sync', 60);
        $this->assertTrue($lock->get());

        try {
            app(RegistrationSyncService::class)->sync();
            $this->fail('Expected an already-running error.');
        } catch (SyncAlreadyRunningException $e) {
            $this->assertStringContainsString('already running', $e->getMessage());
        }

        $this->artisan(RegistrationSync::class)->assertExitCode(1);
        Http::assertNothingSent();
        $lock->release();
    }

    public function test_the_lock_is_released_after_a_failed_run(): void
    {
        Http::fake(['https://registration.test/*' => Http::response('boom', 500)]);

        try {
            app(RegistrationSyncService::class)->sync();
        } catch (RegistrationApiException) {
            // expected
        }

        $lock = Cache::lock('registration-sync', 5);
        $this->assertTrue($lock->get());
        $lock->release();
    }

    public function test_production_refuses_a_plain_http_registration_url(): void
    {
        config(['integration.registration_url' => 'http://registration.test']);
        $this->app['env'] = 'production';
        Http::fake();

        try {
            app(RegistrationClient::class)->changes();
            $this->fail('Expected a refusal.');
        } catch (RegistrationApiException $e) {
            $this->assertStringContainsString('https', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_the_client_sets_a_connect_timeout(): void
    {
        // Laravel's HTTP fake does not expose request options, so check the source.
        $this->assertStringContainsString('connectTimeout(5)', file_get_contents(app_path('Services/RegistrationClient.php')));
    }
}
