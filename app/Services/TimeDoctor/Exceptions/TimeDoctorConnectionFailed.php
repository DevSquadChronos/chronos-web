<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Exceptions;

use RuntimeException;

class TimeDoctorConnectionFailed extends RuntimeException
{
    public static function noEligibleCompany(): self
    {
        return new self(__('This Time Doctor account is not an owner or admin of any company. Sign in with an owner or admin account.'));
    }

    public static function notAdminOfCompany(): self
    {
        return new self(__('This Time Doctor account is not an owner or admin of that company.'));
    }

    public static function signInExpired(): self
    {
        return new self(__('Your Time Doctor sign-in expired. Enter your credentials again.'));
    }

    public static function unavailable(): self
    {
        return new self(__('Time Doctor could not be reached. Try again in a few minutes.'));
    }

    public static function fromClient(TimeDoctorException $exception): self
    {
        return match (true) {
            $exception instanceof TimeDoctorTwoFactorRequiredException,
            $exception instanceof TimeDoctorLoginLockedException,
            $exception instanceof TimeDoctorInvalidCredentialsException => new self($exception->getMessage(), 0, $exception),
            $exception instanceof TimeDoctorTokenExpiredException       => self::signInExpired(),
            default                                                     => self::unavailable(),
        };
    }
}
