<?php

declare(strict_types = 1);

namespace App\Actions\TimeDoctor;

use App\Enums\TimeDoctorConnectionStatus;
use App\Models\TimeDoctorConnection;
use App\Models\User;
use App\Services\TimeDoctor\DTO\TimeDoctorCompany;
use App\Services\TimeDoctor\DTO\TimeDoctorPendingConnection;

class SaveTimeDoctorConnection
{
    public function handle(User $user, TimeDoctorPendingConnection $pending, TimeDoctorCompany $company): TimeDoctorConnection
    {
        $connection = TimeDoctorConnection::query()->firstOrNew();

        $connection->fill([
            'connected_by_user_id' => $user->id,
            'company_id'           => $company->id,
            'company_name'         => $company->name,
            'company_timezone'     => $company->timezone,
            'email'                => $pending->email,
            'password'             => $pending->password,
            'token'                => $pending->token,
            'token_expires_at'     => $pending->tokenExpiresAt,
            'status'               => TimeDoctorConnectionStatus::Connected,
        ]);
        $connection->forceFill(['created_at' => now()])->save();

        return $connection;
    }
}
