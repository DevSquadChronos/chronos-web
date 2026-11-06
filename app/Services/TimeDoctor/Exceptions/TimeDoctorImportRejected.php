<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Exceptions;

use RuntimeException;

class TimeDoctorImportRejected extends RuntimeException
{
    public static function notConnected(): self
    {
        return new self(__('Connect Time Doctor before importing.'));
    }

    public static function credentialsMissing(): self
    {
        return new self(__('The Time Doctor credentials are no longer stored. Reconnect Time Doctor to import.'));
    }

    public static function alreadyRunning(): self
    {
        return new self(__('A Time Doctor import is already running.'));
    }

    public static function notResumable(): self
    {
        return new self(__('Only a failed import can be resumed.'));
    }
}
