<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Data;

use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use Carbon\CarbonImmutable;

readonly class TimeDoctorWorklogEntry
{
    public function __construct(
        public CarbonImmutable $start,
        public ?int $time,
        public ?string $mode,
        public string $userId,
        public ?string $taskId,
        public ?string $projectId,
        public ?string $taskName,
        public ?string $projectName,
        public ?string $reason,
    ) {}

    /**
     * @param array<string, mixed> $row
     *
     * @throws TimeDoctorException
     */
    public static function fromArray(array $row): self
    {
        $start = TimeDoctorValue::date($row['start'] ?? null);
        $time  = $row['time'] ?? null;

        if (!$start instanceof CarbonImmutable) {
            throw TimeDoctorException::unexpectedResponse();
        }

        return new self(
            $start,
            is_numeric($time) ? (int) $time : null,
            TimeDoctorValue::nullableString($row['mode'] ?? null),
            TimeDoctorValue::id($row['userId'] ?? null),
            TimeDoctorValue::nullableId($row['taskId'] ?? null),
            TimeDoctorValue::nullableId($row['projectId'] ?? null),
            TimeDoctorValue::nullableString($row['taskName'] ?? null),
            TimeDoctorValue::nullableString($row['projectName'] ?? null),
            TimeDoctorValue::nullableString($row['reason'] ?? null),
        );
    }

    /**
     * Time Doctor publishes no running flag. An entry whose duration is missing, null or not
     * positive is still open and must not be imported until it closes.
     */
    public function isRunning(): bool
    {
        return $this->time === null || $this->time <= 0;
    }
}
