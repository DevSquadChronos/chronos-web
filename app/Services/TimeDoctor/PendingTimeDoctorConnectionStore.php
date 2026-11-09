<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor;

use App\Models\Organization;
use App\Models\User;
use App\Services\TimeDoctor\DTO\TimeDoctorCompany;
use App\Services\TimeDoctor\DTO\TimeDoctorPendingConnection;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/** Keeps a sign-in server-side, encrypted in the session, while the admin picks a company. */
class PendingTimeDoctorConnectionStore
{
    private const string SESSION_KEY = 'time_doctor_pending_connect';

    private const int TTL_MINUTES = 15;

    public function put(Session $session, User $user, TimeDoctorPendingConnection $pending): void
    {
        /** @var Organization $organization */
        $organization = tenant();

        $session->put(self::SESSION_KEY, Crypt::encryptString(json_encode([
            'organization_id' => $organization->id,
            'user_id'         => $user->id,
            'created_at'      => now()->getTimestamp(),
            'email'           => $pending->email,
            'password'        => $pending->password,
            'token'           => $pending->token,
            'expires_at'      => $pending->tokenExpiresAt?->toIso8601String(),
            'companies'       => array_map(fn(TimeDoctorCompany $company) => [
                'id'       => $company->id,
                'name'     => $company->name,
                'role'     => $company->role,
                'timezone' => $company->timezone,
            ], $pending->companies),
        ], JSON_THROW_ON_ERROR)));
    }

    public function get(Session $session, User $user): ?TimeDoctorPendingConnection
    {
        /** @var Organization $organization */
        $organization = tenant();

        $payload = $session->get(self::SESSION_KEY);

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
            || !is_string($data['email'] ?? null)
            || !is_string($data['password'] ?? null)
            || !is_string($data['token'] ?? null)
            || !is_array($data['companies'] ?? null)
        ) {
            return null;
        }

        return new TimeDoctorPendingConnection(
            $data['email'],
            $data['password'],
            $data['token'],
            is_string($data['expires_at'] ?? null) ? CarbonImmutable::parse($data['expires_at']) : null,
            array_values(array_map(
                fn(array $row) => new TimeDoctorCompany((string) $row['id'], (string) $row['name'], $row['role'] ?? null, $row['timezone'] ?? null),
                array_filter($data['companies'], is_array(...)),
            )),
        );
    }

    /** @return list<array{id: string, name: string}>|null */
    public function companies(Session $session, User $user): ?array
    {
        $pending = $this->get($session, $user);

        if (!$pending instanceof TimeDoctorPendingConnection) {
            return null;
        }

        return array_map(fn(TimeDoctorCompany $company) => ['id' => $company->id, 'name' => $company->name], $pending->companies);
    }

    public function forget(Session $session): void
    {
        $session->forget(self::SESSION_KEY);
    }
}
