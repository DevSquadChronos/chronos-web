<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\DTO;

use App\Services\TimeDoctor\Exceptions\TimeDoctorException;

readonly class TimeDoctorProject
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $slug,
        public bool $archived,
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
            TimeDoctorValue::nullableString($row['slug'] ?? null),
            (bool) ($row['archived'] ?? $row['deleted'] ?? false),
        );
    }
}
