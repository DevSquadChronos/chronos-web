<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Exceptions;

class TimeDoctorTokenExpiredException extends TimeDoctorException
{
    public static function make(): self
    {
        return new self(__('The Time Doctor token is invalid or expired. Log in again.'), 401);
    }
}
