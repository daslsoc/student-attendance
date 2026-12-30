<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\ClassModel;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * OPS-12: bad `present_students` input is a validation error, not a 500, and
 * teacher names / student lists stay out of the info log.
 */
class PresentStudentsValidationTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: mixed}> */
    public static function badInputs(): array
    {
        return [
            'not json' => ['attendance.submit', 'not json'],
            'json object' => ['attendance.submit', '{"a":"S1"}'],
            'json scalar' => ['attendance.submit', '5'],
            'nested array' => ['attendance.submit', '[["S1"]]'],
            'null item' => ['attendance.submit', '[null]'],
            'unknown student' => ['attendance.submit', '["NOPE"]'],
            'too many' => ['attendance.submit', '['.implode(',', range(1, 1001)).']'],
            'array not string' => ['attendance.submit', ['S1']],
            'books: not json' => ['book_distribution.submit', 'nope'],
            'books: object' => ['book_distribution.submit', '{"a":1}'],
        ];
    }

    /**
     * @dataProvider badInputs
     */
    #[DataProvider('badInputs')]
    public function test_bad_present_students_gives_a_validation_error(string $route, mixed $value): void
    {
        $this->actingAsTeacher();
        $subject = Subject::factory()->create();
        $class = ClassModel::factory()->create();

        $this->post(route($route), [
            'subject_id' => $subject->id,
            'class_id' => $class->id,
            'present_students' => $value,
        ])->assertSessionHasErrors('present_students');

        $this->assertSame(0, Attendance::count());
    }

    public function test_good_input_including_integers_still_works(): void
    {
        $this->actingAsTeacher();
        $subject = Subject::factory()->create();
        $class = ClassModel::factory()->create();
        Student::create(['student_number' => '1', 'first_name' => 'A', 'last_name' => 'B']);
        Student::create(['student_number' => 'S2', 'first_name' => 'C', 'last_name' => 'D']);

        $this->post(route('attendance.submit'), [
            'subject_id' => $subject->id,
            'class_id' => $class->id,
            'present_students' => '[1,"S2"]',
        ])->assertSessionHasNoErrors()->assertRedirect(route('attendance.selection'));

        $this->assertSame(2, Attendance::count());
    }

    public function test_info_logs_carry_the_teacher_id_not_the_name(): void
    {
        $teacher = User::factory()->create(['name' => 'Zebediah Quux']);
        $this->actingAsTeacher($teacher);
        $subject = Subject::factory()->create();
        $class = ClassModel::factory()->create();
        Student::create(['student_number' => 'S9', 'first_name' => 'A', 'last_name' => 'B']);
        Log::spy();

        $this->post(route('attendance.submit'), ['subject_id' => $subject->id, 'class_id' => $class->id, 'present_students' => '["S9"]']);
        $this->post(route('book_distribution.submit'), ['subject_id' => $subject->id, 'class_id' => $class->id, 'present_students' => '["S9"]']);

        Log::shouldHaveReceived('info')
            ->withArgs(fn ($message) => str_contains($message, "Teacher {$teacher->id} "))
            ->twice();
        Log::shouldNotHaveReceived('info', [\Mockery::on(fn ($m) => is_string($m) && str_contains($m, 'Zebediah')), \Mockery::any()]);
    }
}
