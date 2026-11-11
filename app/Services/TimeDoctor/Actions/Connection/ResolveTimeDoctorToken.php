<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Connection;

use App\Models\TimeDoctorConnection;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Facades\TimeDoctor;

class ResolveTimeDoctorToken
{
    /**
     * Returns the stored token while it is still valid, otherwise logs in again and stores the new one.
     * `$forceLogin` skips the stored token.
     *
     * @throws TimeDoctorException
     */
    public function handle(TimeDoctorConnection $connection, bool $forceLogin = false): string
    {
        $stillValid = !$forceLogin
            && $connection->token !== null
            && ($connection->token_expires_at === null || $connection->token_expires_at->isAfter(now()->addMinute()));

        if ($stillValid) {
            return (string) $connection->token;
        }

        $login = TimeDoctor::auth()->login((string) $connection->email, (string) $connection->password);

        $connection->forceFill([
            'token'            => $login->token,
            'token_expires_at' => $login->expiresAt,
        ])->save();

        return $login->token;
    }
}
