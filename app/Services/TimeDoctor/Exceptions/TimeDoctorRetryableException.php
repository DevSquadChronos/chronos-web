<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Exceptions;

use Throwable;

/** Rate limit, outage or network failure that outlasted the retry budget; the caller may retry later. */
class TimeDoctorRetryableException extends TimeDoctorException
{
    public function __construct(string $message, public readonly int $retryAfter, ?int $status = null, ?Throwable $previous = null)
    {
        parent::__construct($message, $status, $previous);
    }

    public static function exhausted(?int $status, int $retryAfter, ?Throwable $previous = null): self
    {
        $reason = $status === null ? 'a connection failure' : "status {$status}";

        return new self("Time Doctor is unavailable ({$reason}). Retry in {$retryAfter}s.", $retryAfter, $status, $previous);
    }
}
