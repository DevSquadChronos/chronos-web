<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Exceptions;

use RuntimeException;
use Throwable;

class TimeDoctorException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $status = null, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public static function requestFailed(int $status): self
    {
        return new self(__('Time Doctor request failed with status :status.', ['status' => $status]), $status);
    }

    public static function unexpectedResponse(): self
    {
        return new self(__('Time Doctor returned an unexpected response.'));
    }
}
