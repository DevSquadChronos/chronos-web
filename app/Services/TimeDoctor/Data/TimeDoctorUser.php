<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Data;

use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use Carbon\CarbonImmutable;

readonly class TimeDoctorUser
{
    public function __construct(
        public string $id,
        public ?string $email,
        public string $name,
        public bool $active,
        public ?CarbonImmutable $deletedAt,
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
            TimeDoctorValue::nullableString($row['email'] ?? null),
            TimeDoctorValue::name($row['name'] ?? null),
            (bool) ($row['active'] ?? true),
            TimeDoctorValue::date($row['deletedAt'] ?? null),
        );
    }
}
