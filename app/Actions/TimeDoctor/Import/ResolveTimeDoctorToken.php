<?php

declare(strict_types = 1);

namespace App\Actions\TimeDoctor\Import;

use App\Models\TimeDoctorConnection;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\TimeDoctorService;

class ResolveTimeDoctorToken
{
    public function __construct(private readonly TimeDoctorService $service) {}

    /** @throws TimeDoctorException */
    public function handle(TimeDoctorConnection $connection): string
    {
        $stillValid = $connection->token !== null
            && ($connection->token_expires_at === null || $connection->token_expires_at->isAfter(now()->addMinute()));

        return $stillValid ? (string) $connection->token : $this->refresh($connection);
    }

    /** @throws TimeDoctorException */
    public function refresh(TimeDoctorConnection $connection): string
    {
        $login = $this->service->login((string) $connection->email, (string) $connection->password);

        $connection->forceFill([
            'token'            => $login->token,
            'token_expires_at' => $login->expiresAt,
        ])->save();

        return $login->token;
    }
}
