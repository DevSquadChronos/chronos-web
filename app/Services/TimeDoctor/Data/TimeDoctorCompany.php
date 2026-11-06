<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Data;

use App\Services\TimeDoctor\Exceptions\TimeDoctorException;

readonly class TimeDoctorCompany
{
    private const array ADMIN_ROLES = ['owner', 'admin'];

    public function __construct(
        public string $id,
        public string $name,
        public ?string $role,
        public ?string $timezone,
    ) {}

    /**
     * @param array<string, mixed> $row
     *
     * @throws TimeDoctorException
     */
    public static function fromArray(array $row): self
    {
        return new self(
            TimeDoctorValue::id($row['id'] ?? null),
            TimeDoctorValue::name($row['name'] ?? null),
            TimeDoctorValue::nullableString($row['role'] ?? $row['userRole'] ?? null),
            TimeDoctorValue::nullableString($row['timezone'] ?? null),
        );
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, self::ADMIN_ROLES, true);
    }
}
