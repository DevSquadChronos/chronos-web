<?php

declare(strict_types = 1);

namespace App\Rules;

use App\Support\DateFormat;
use Closure;
use DateTimeImmutable;
use Illuminate\Contracts\Validation\ValidationRule;

class Iso8601Instant implements ValidationRule
{
    /** @var array<int, string> */
    public const array FORMATS = [
        DateFormat::ISO_8601_OFFSET,
        'Y-m-d\TH:i:s.vP',
        'Y-m-d\TH:i:s\Z',
        'Y-m-d\TH:i:s.v\Z',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value) || !$this->matchesAnyFormat($value)) {
            $fail('The :attribute must be an ISO 8601 instant carrying a time zone, such as 2026-09-04T13:00:00.000Z.');
        }
    }

    private function matchesAnyFormat(string $value): bool
    {
        foreach (self::FORMATS as $format) {
            $parsed = DateTimeImmutable::createFromFormat('!' . $format, $value);

            if ($parsed instanceof DateTimeImmutable && $parsed->format($format) === $value) {
                return true;
            }
        }

        return false;
    }
}
