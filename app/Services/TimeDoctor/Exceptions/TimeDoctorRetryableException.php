<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Exceptions;

use Throwable;

/** Rate limit, outage or network failure that that the caller may retry later after `retryAfter` seconds. */
class TimeDoctorRetryableException extends TimeDoctorException
{
    public function __construct(string $message, public readonly int $retryAfter, ?int $status = null, ?Throwable $previous = null)
    {
        parent::__construct($message, $status, $previous);
    }

    public static function unavailable(?int $status, int $retryAfter): self
    {
        $reason = $status === null ? 'a connection failure' : "status {$status}";

        return new self("Time Doctor is unavailable ({$reason}). Retry in {$retryAfter}s.", $retryAfter, $status);
    }
}
