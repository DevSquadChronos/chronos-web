<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Exceptions;

class TimeDoctorLoginLockedException extends TimeDoctorException
{
    public static function make(?int $status = null): self
    {
        return new self(__('Time Doctor locked this account after too many failed logins. Try again later.'), $status);
    }
}
