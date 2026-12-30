<?php

namespace App\Rules;

use App\Models\Student;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A JSON array of student numbers (strings or ints), as posted by the
 * attendance and book-distribution grids. Anything else is a validation error
 * instead of a 500 from array_diff() further down.
 */
class StudentNumberList implements ValidationRule
{
    public const MAX_ITEMS = 1000;

    public const MAX_LENGTH = 64;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || strlen($value) > 65536) {
            $fail('The :attribute must be a JSON list of student numbers.');

            return;
        }

        $list = json_decode($value, true);

        if (! is_array($list) || ! array_is_list($list) || count($list) > self::MAX_ITEMS) {
            $fail('The :attribute must be a JSON list of at most '.self::MAX_ITEMS.' student numbers.');

            return;
        }

        foreach ($list as $item) {
            $ok = (is_int($item) && $item >= 0)
                || (is_string($item) && $item !== '' && strlen($item) <= self::MAX_LENGTH);
            if (! $ok) {
                $fail('The :attribute contains an invalid student number.');

                return;
            }
        }

        // Unknown numbers would hit the attendance foreign key and 500.
        $numbers = self::decode($value);
        if ($numbers !== [] && Student::whereIn('student_number', $numbers)->count() !== count($numbers)) {
            $fail('The :attribute contains a student number that does not exist.');
        }
    }

    /**
     * Decode an already-validated value into a list of string student numbers.
     *
     * @return array<int, string>
     */
    public static function decode(string $value): array
    {
        return array_values(array_unique(array_map('strval', json_decode($value, true))));
    }
}
