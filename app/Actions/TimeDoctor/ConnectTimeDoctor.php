<?php

declare(strict_types = 1);

namespace App\Actions\TimeDoctor;

use App\Enums\TimeDoctorConnectionStatus;
use App\Models\Organization;
use App\Models\TimeDoctorConnection;
use App\Models\User;
use App\Services\TimeDoctor\Data\TimeDoctorCompany;
use App\Services\TimeDoctor\Data\TimeDoctorPendingConnection;
use App\Services\TimeDoctor\Exceptions\TimeDoctorConnectionFailed;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorTokenExpiredException;
use App\Services\TimeDoctor\TimeDoctorService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Throwable;

class ConnectTimeDoctor
{
    private const string PENDING_SESSION_KEY = 'time_doctor_pending_connect';

    private const int PENDING_TTL_MINUTES = 15;

    public function __construct(private readonly TimeDoctorService $timeDoctor) {}

    /**
     * Signs in and saves the connection when exactly one company is eligible; otherwise keeps the
     * sign-in server-side and returns null so the admin can pick a company.
     *
     * @throws TimeDoctorConnectionFailed
     */
    public function handle(Session $session, User $user, string $email, string $password): ?TimeDoctorConnection
    {
        $this->forgetPending($session);

        try {
            $token         = $this->timeDoctor->login($email, $password);
            $authorization = $this->timeDoctor->authorization($token->token);
        } catch (TimeDoctorException $exception) {
            $this->logFailure($exception);

            throw TimeDoctorConnectionFailed::fromClient($exception);
        }

        $eligible = array_values(array_filter($authorization->companies, fn(TimeDoctorCompany $company) => $company->isAdmin()));

        if ($eligible === []) {
            throw TimeDoctorConnectionFailed::noEligibleCompany();
        }

        $pending = new TimeDoctorPendingConnection($email, $password, $token->token, $token->expiresAt, $eligible);

        if (count($eligible) === 1) {
            return $this->save($user, $pending, $eligible[0]);
        }

        $this->storePending($session, $user, $pending);

        return null;
    }

    /** @throws TimeDoctorConnectionFailed */
    public function selectCompany(Session $session, User $user, string $companyId): TimeDoctorConnection
    {
        $pending = $this->readPending($session, $user) ?? throw TimeDoctorConnectionFailed::signInExpired();

        if (!in_array($companyId, array_map(fn(TimeDoctorCompany $company) => $company->id, $pending->companies), true)) {
            throw TimeDoctorConnectionFailed::notAdminOfCompany();
        }

        try {
            $authorization = $this->timeDoctor->authorization($pending->token);
        } catch (TimeDoctorTokenExpiredException $exception) {
            $this->forgetPending($session);

            throw TimeDoctorConnectionFailed::fromClient($exception);
        } catch (TimeDoctorException $exception) {
            $this->logFailure($exception);

            throw TimeDoctorConnectionFailed::fromClient($exception);
        }

        $company = $authorization->company($companyId);

        if (!$company instanceof TimeDoctorCompany || !$company->isAdmin()) {
            throw TimeDoctorConnectionFailed::notAdminOfCompany();
        }

        $connection = $this->save($user, $pending, $company);

        $this->forgetPending($session);

        return $connection;
    }

    /** @return list<array{id: string, name: string}>|null */
    public function pendingCompanies(Session $session, User $user): ?array
    {
        $pending = $this->readPending($session, $user);

        if (!$pending instanceof TimeDoctorPendingConnection) {
            return null;
        }

        return array_map(fn(TimeDoctorCompany $company) => ['id' => $company->id, 'name' => $company->name], $pending->companies);
    }

    public function forgetPending(Session $session): void
    {
        $session->forget(self::PENDING_SESSION_KEY);
    }

    private function save(User $user, TimeDoctorPendingConnection $pending, TimeDoctorCompany $company): TimeDoctorConnection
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

    private function storePending(Session $session, User $user, TimeDoctorPendingConnection $pending): void
    {
        /** @var Organization $organization */
        $organization = tenant();

        $session->put(self::PENDING_SESSION_KEY, Crypt::encryptString(json_encode([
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

    private function readPending(Session $session, User $user): ?TimeDoctorPendingConnection
    {
        /** @var Organization $organization */
        $organization = tenant();

        $payload = $session->get(self::PENDING_SESSION_KEY);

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
            || now()->getTimestamp() - $data['created_at'] > self::PENDING_TTL_MINUTES * 60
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

    private function logFailure(TimeDoctorException $exception): void
    {
        /** @var Organization $organization */
        $organization = tenant();

        Log::warning('Time Doctor connect failed', [
            'organization_id' => $organization->id,
            'exception'       => $exception::class,
            'status'          => $exception->status,
        ]);
    }
}
