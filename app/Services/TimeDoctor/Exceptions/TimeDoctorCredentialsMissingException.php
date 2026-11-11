<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Exceptions;

class TimeDoctorCredentialsMissingException extends TimeDoctorException
{
    public static function make(): self
    {
        return new self(__('The Time Doctor credentials are no longer stored. Reconnect Time Doctor and resume the import.'));
    }
}
