<?php

declare(strict_types = 1);

namespace App\DTO\Reports;

use Illuminate\Contracts\Support\Arrayable;

/** @implements Arrayable<string, mixed> */
class ManualEditLogEntryDTO implements Arrayable
{
    /**
     * @param 'added'|'edited'|'deleted' $type
     * @param ?array{startedAt: string, endedAt: ?string} $before
     * @param ?array{startedAt: string, endedAt: ?string} $after
     */
    public function __construct(
        public readonly int $id,
        public readonly string $day,
        public readonly string $person,
        public readonly string $changedAt,
        public readonly string $type,
        public readonly ?array $before,
        public readonly ?array $after,
        public readonly int $differenceSeconds,
        public readonly string $changedBy,
        public readonly string $reason,
    ) {}

    /**
     * @return array{
     *     id: int,
     *     day: string,
     *     person: string,
     *     changedAt: string,
     *     type: 'added'|'edited'|'deleted',
     *     before: ?array{startedAt: string, endedAt: ?string},
     *     after: ?array{startedAt: string, endedAt: ?string},
     *     differenceSeconds: int,
     *     changedBy: string,
     *     reason: string
     * }
     */
    public function toArray(): array
    {
        return [
            'id'                => $this->id,
            'day'               => $this->day,
            'person'            => $this->person,
            'changedAt'         => $this->changedAt,
            'type'              => $this->type,
            'before'            => $this->before,
            'after'             => $this->after,
            'differenceSeconds' => $this->differenceSeconds,
            'changedBy'         => $this->changedBy,
            'reason'            => $this->reason,
        ];
    }
}
