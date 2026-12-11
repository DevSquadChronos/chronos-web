<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Connection;

use App\Models\Organization;
use App\Models\User;
use App\Services\TimeDoctor\DTO\TimeDoctorPendingConnection;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/** Reads back what {@see StorePendingTimeDoctorConnection} saved; null when absent, stale, tampered with or someone else's. */
class ResolvePendingTimeDoctorConnection
{
    private const int TTL_MINUTES = 15;

    public function handle(Session $session, User $user): ?TimeDoctorPendingConnection
    {
        /** @var Organization $organization */
        $organization = tenant();

        $payload = $session->get(TimeDoctorPendingConnection::SESSION_KEY);

        if (!is_string($payload)) {
            return null;
        }

        try {
            $data = json_decode(Crypt::decryptString($payload), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }

        if (
            !is_array($data)
            || ($data['organization_id'] ?? null) !== $organization->id
            || ($data['user_id'] ?? null) !== $user->id
            || !is_int($data['created_at'] ?? null)
            || now()->getTimestamp() - $data['created_at'] > self::TTL_MINUTES * 60
        ) {
            return null;
        }

        return TimeDoctorPendingConnection::fromPayload($data);
    }
}
