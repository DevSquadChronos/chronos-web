<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\DTO;

use Carbon\CarbonImmutable;

readonly class TimeDoctorPendingConnection
{
    public const string SESSION_KEY = 'time_doctor_pending_connect';

    /** @param list<TimeDoctorCompany> $companies eligible (owner or admin) companies only */
    public function __construct(
        public string $email,
        public string $password,
        public string $token,
        public ?CarbonImmutable $tokenExpiresAt,
        public array $companies,
    ) {}

    /**
     * Rebuilds a pending connection from {@see toPayload()}; null when the payload is malformed.
     *
     * @param array<string, mixed> $data
     */
    public static function fromPayload(array $data): ?self
    {
        if (
            !is_string($data['email'] ?? null)
            || !is_string($data['password'] ?? null)
            || !is_string($data['token'] ?? null)
            || !is_array($data['companies'] ?? null)
        ) {
            return null;
        }

        return new self(
            $data['email'],
            $data['password'],
            $data['token'],
            is_string($data['expires_at'] ?? null) ? CarbonImmutable::parse($data['expires_at']) : null,
            array_values(array_map(
                fn(array $row): TimeDoctorCompany => new TimeDoctorCompany((string) $row['id'], (string) $row['name'], $row['role'] ?? null, $row['timezone'] ?? null),
                array_filter($data['companies'], is_array(...)),
            )),
        );
    }

    /** @return array<string, mixed> */
    public function toPayload(): array
    {
        return [
            'email'      => $this->email,
            'password'   => $this->password,
            'token'      => $this->token,
            'expires_at' => $this->tokenExpiresAt?->toIso8601String(),
            'companies'  => array_map(fn(TimeDoctorCompany $company): array => [
                'id'       => $company->id,
                'name'     => $company->name,
                'role'     => $company->role,
                'timezone' => $company->timezone,
            ], $this->companies),
        ];
    }

    /** @return list<array{id: string, name: string}> */
    public function companyChoices(): array
    {
        return array_map(fn(TimeDoctorCompany $company): array => ['id' => $company->id, 'name' => $company->name], $this->companies);
    }
}
