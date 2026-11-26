<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Connection;

use App\Models\Organization;
use App\Models\User;
use App\Services\TimeDoctor\DTO\TimeDoctorPendingConnection;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Crypt;

/** Keeps a sign-in server-side, encrypted in the session, while the admin picks a company. */
class StorePendingTimeDoctorConnection
{
    public function handle(Session $session, User $user, TimeDoctorPendingConnection $pending): void
    {
        /** @var Organization $organization */
        $organization = tenant();

        $session->put(TimeDoctorPendingConnection::SESSION_KEY, Crypt::encryptString(json_encode([
            'organization_id' => $organization->id,
            'user_id'         => $user->id,
            'created_at'      => now()->getTimestamp(),
            ...$pending->toPayload(),
        ], JSON_THROW_ON_ERROR)));
    }
}
