<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Data;

use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use Carbon\CarbonImmutable;

readonly class TimeDoctorTask
{
    public function __construct(
        public string $id,
        public ?string $projectId,
        public string $name,
        public ?string $status,
        public bool $active,
        public ?CarbonImmutable $deletedAt,
        public ?CarbonImmutable $modifiedAt,
    ) {}

    /**
     * @param array<string, mixed> $row
     *
     * @throws TimeDoctorException
     */
    public static function fromArray(array $row): self
    {
        $project = $row['project'] ?? null;

        return new self(
            TimeDoctorValue::id($row['id'] ?? null),
            TimeDoctorValue::nullableId(is_array($project) ? ($project['id'] ?? null) : ($row['projectId'] ?? null)),
            TimeDoctorValue::name($row['name'] ?? null),
            TimeDoctorValue::nullableString($row['status'] ?? null),
            (bool) ($row['active'] ?? true),
            TimeDoctorValue::date($row['deletedAt'] ?? null),
            TimeDoctorValue::date($row['modifiedAt'] ?? null),
        );
    }
}
