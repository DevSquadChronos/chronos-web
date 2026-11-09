<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions;

use App\Models\TimeDoctorConnection;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\TimeDoctorService;

class RefreshTimeDoctorToken
{
    public function __construct(private readonly TimeDoctorService $service) {}

    /** @throws TimeDoctorException */
    public function handle(TimeDoctorConnection $connection): string
    {
        $login = $this->service->login((string) $connection->email, (string) $connection->password);

        $connection->forceFill([
            'token'            => $login->token,
            'token_expires_at' => $login->expiresAt,
        ])->save();

        return $login->token;
    }
}
