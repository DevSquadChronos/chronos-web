<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Reports\ManualEditLogEntryDTO;
use App\Enums\TimeEntryAdjustmentAction;
use App\Models\TimeEntryAdjustment;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Turns one adjustment from QueryManualEditLog into a log row. Intervals come from the recorded snapshots; changes
 * recorded without them (additions before snapshots were stored) fall back to the entry's current interval.
 */
class BuildManualEditLogEntry
{
    public const string DELETED_USER = 'Deleted user';

    /**
     * User names by id for the entry owners and the people who made the changes, as handle() expects them.
     *
     * @param iterable<int, TimeEntryAdjustment> $adjustments
     * @return array<int, string>
     */
    public function names(iterable $adjustments): array
    {
        return User::query()
            ->whereKey(collect($adjustments)->flatMap(fn(TimeEntryAdjustment $adjustment) => [$adjustment->user_id, $adjustment->getAttribute('entry_user_id')])->unique()->all())
            ->pluck('name', 'id')
            ->all();
    }

    /** @param array<int, string> $names user names by id, for the entry owners and the people who made the changes */
    public function handle(TimeEntryAdjustment $adjustment, string $timezone, array $names): ManualEditLogEntryDTO
    {
        $current = [
            'startedAt' => $this->instant((string) $adjustment->getAttribute('entry_started_at')),
            'endedAt'   => $this->nullableInstant($adjustment->getAttribute('entry_ended_at')),
        ];

        $before = $adjustment->action === TimeEntryAdjustmentAction::Created ? null : $this->interval($adjustment->changes['before'] ?? []) ?? $current;
        $after  = $adjustment->action === TimeEntryAdjustmentAction::Deleted ? null : $this->interval($adjustment->changes['after'] ?? []) ?? $current;

        $ownerId = (int) $adjustment->getAttribute('entry_user_id');

        return new ManualEditLogEntryDTO(
            id: $adjustment->id,
            day: CarbonImmutable::parse($current['startedAt'])->setTimezone($timezone)->toDateString(),
            person: $names[$ownerId] ?? __(self::DELETED_USER),
            changedAt: CarbonImmutable::instance($adjustment->created_at ?? CarbonImmutable::now())->utc()->toIso8601ZuluString('millisecond'),
            type: match ($adjustment->action) {
                TimeEntryAdjustmentAction::Created => 'added',
                TimeEntryAdjustmentAction::Updated => 'edited',
                TimeEntryAdjustmentAction::Deleted => 'deleted',
            },
            before: $before,
            after: $after,
            differenceSeconds: $this->seconds($after) - $this->seconds($before),
            changedBy: $names[$adjustment->user_id] ?? __(self::DELETED_USER),
            reason: $adjustment->reason,
        );
    }

    /**
     * @param array<string, mixed> $snapshot
     * @return ?array{startedAt: string, endedAt: ?string}
     */
    private function interval(array $snapshot): ?array
    {
        if (!isset($snapshot['started_at']) || !is_string($snapshot['started_at'])) {
            return null;
        }

        return [
            'startedAt' => $this->instant($snapshot['started_at']),
            'endedAt'   => $this->nullableInstant($snapshot['ended_at'] ?? null),
        ];
    }

    /** @param ?array{startedAt: string, endedAt: ?string} $interval */
    private function seconds(?array $interval): int
    {
        if ($interval === null || $interval['endedAt'] === null) {
            return 0;
        }

        return (int) CarbonImmutable::parse($interval['startedAt'])->diffInSeconds(CarbonImmutable::parse($interval['endedAt']));
    }

    private function nullableInstant(mixed $value): ?string
    {
        return is_string($value) ? $this->instant($value) : null;
    }

    private function instant(string $value): string
    {
        return CarbonImmutable::parse($value, 'UTC')->utc()->toIso8601ZuluString('millisecond');
    }
}
