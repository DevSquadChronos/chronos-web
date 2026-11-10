<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Connection;

use App\Models\TimeDoctorConnection;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;

class ResolveTimeDoctorToken
{
    public function __construct(private readonly RefreshTimeDoctorToken $refreshToken) {}

    /** @throws TimeDoctorException */
    public function handle(TimeDoctorConnection $connection): string
    {
        $stillValid = $connection->token !== null
            && ($connection->token_expires_at === null || $connection->token_expires_at->isAfter(now()->addMinute()));

        return $stillValid ? (string) $connection->token : $this->refreshToken->handle($connection);
    }
}
