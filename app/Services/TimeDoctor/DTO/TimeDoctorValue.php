<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\DTO;

use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

/** Shared, lossless coercions for Time Doctor payloads. Strings are never altered. */
final class TimeDoctorValue
{
    /** @throws TimeDoctorException */
    public static function id(mixed $value): string
    {
        if ((is_string($value) && $value !== '') || is_int($value)) {
            return (string) $value;
        }

        throw TimeDoctorException::unexpectedResponse();
    }

    public static function nullableId(mixed $value): ?string
    {
        return (is_string($value) && $value !== '') || is_int($value) ? (string) $value : null;
    }

    /** @throws TimeDoctorException */
    public static function name(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        throw TimeDoctorException::unexpectedResponse();
    }

    public static function nullableString(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /** @throws TimeDoctorException */
    public static function date(mixed $value): ?CarbonImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, 'UTC')->utc();
        } catch (InvalidFormatException $exception) {
            throw new TimeDoctorException(__('Time Doctor returned an unreadable date.'), null, $exception);
        }
    }
}
