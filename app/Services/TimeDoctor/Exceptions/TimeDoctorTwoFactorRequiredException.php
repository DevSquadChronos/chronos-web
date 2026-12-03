<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Exceptions;

class TimeDoctorTwoFactorRequiredException extends TimeDoctorException
{
    public static function make(?int $status = null): self
    {
        return new self(__('Two-factor authentication is not supported. Disable it on the Time Doctor account and try again.'), $status);
    }
}
