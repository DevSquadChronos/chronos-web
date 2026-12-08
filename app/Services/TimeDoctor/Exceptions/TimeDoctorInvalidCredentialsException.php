<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Exceptions;

class TimeDoctorInvalidCredentialsException extends TimeDoctorException
{
    public static function make(?int $status = null): self
    {
        return new self(__('The Time Doctor email or password is incorrect.'), $status);
    }
}
