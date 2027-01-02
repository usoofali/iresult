<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class AcademicSessionRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('The :attribute must be in YYYY/YYYY consecutive year format (e.g. 2025/2026).');

            return;
        }

        $trimmed = trim($value);
        if (! preg_match('/^(\d{4})\/(\d{4})$/', $trimmed, $matches)) {
            $fail('The :attribute must be in YYYY/YYYY consecutive year format (e.g. 2025/2026).');

            return;
        }

        $startYear = (int) $matches[1];
        $endYear = (int) $matches[2];

        if ($startYear < 1990 || $startYear > 2099 || $endYear !== $startYear + 1) {
            $fail('The :attribute must be two consecutive years in YYYY/YYYY format (e.g. 2025/2026).');
        }
    }
}
