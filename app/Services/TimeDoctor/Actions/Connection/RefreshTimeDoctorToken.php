<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Connection;

use App\Models\TimeDoctorConnection;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Facades\TimeDoctor;

class RefreshTimeDoctorToken
{
    /** @throws TimeDoctorException */
    public function handle(TimeDoctorConnection $connection): string
    {
        $login = TimeDoctor::auth()->login((string) $connection->email, (string) $connection->password);

        $connection->forceFill([
            'token'            => $login->token,
            'token_expires_at' => $login->expiresAt,
        ])->save();

        return $login->token;
    }
}
