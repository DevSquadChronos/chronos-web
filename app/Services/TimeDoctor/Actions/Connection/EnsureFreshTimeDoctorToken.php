<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Connection;

use App\Models\TimeDoctorConnection;
use App\Services\TimeDoctor\Exceptions\TimeDoctorCredentialsMissingException;
use App\Services\TimeDoctor\Facades\TimeDoctor;

class EnsureFreshTimeDoctorToken
{
    private const int EXPIRY_MARGIN_MINUTES = 5;

    /**
     * Returns the stored token, or logs in again when it is missing, about to expire or `$forceLogin` is set.
     *
     * @throws TimeDoctorCredentialsMissingException
     */
    public function handle(TimeDoctorConnection $connection, bool $forceLogin = false): string
    {
        $isFresh = !is_null($connection->token)
            && $connection->token_expires_at?->isAfter(now()->addMinutes(self::EXPIRY_MARGIN_MINUTES)) === true;

        if ($isFresh && !$forceLogin) {
            return (string) $connection->token;
        }

        if (!$connection->credentialsAreStored()) {
            throw TimeDoctorCredentialsMissingException::make();
        }

        $login = TimeDoctor::auth()->login((string) $connection->email, (string) $connection->password);

        $connection->forceFill(['token' => $login->token, 'token_expires_at' => $login->expiresAt])->save();

        return $login->token;
    }
}
