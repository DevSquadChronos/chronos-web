<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Reports\ManualTimeRowDTO;
use App\DTO\Reports\ManualTimeSummaryDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\Enums\TimeEntryAdjustmentAction;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Manual time per person: entries added by hand at their current length, plus the time edits added to other
 * entries. Shortening or deleting never lowers it, and entries that no longer exist do not count. Paid time off,
 * whether approved or sent by the integration API, is neither manual nor tracked time: it has its own report tab.
 * Only people with manual time in the period are listed.
 */
class BuildManualTimeSummary
{
    private const float HIGH_MANUAL_SHARE = 10.0;

    public function handle(ReportQueryDTO $query): ManualTimeSummaryDTO
    {
        $tracked                                 = $this->trackedSeconds($query);
        ['manual' => $manual, 'edits' => $edits] = $this->manualSecondsAndEdits($query);

        $tracked = $tracked->filter(fn(int $seconds, int $userId) => ($manual[$userId] ?? 0) > 0);
        $names   = User::query()->whereKey($tracked->keys())->pluck('name', 'id');

        $rows = array_values($tracked
            ->map(fn(int $seconds, int $userId) => new ManualTimeRowDTO(
                userId: $userId,
                name: (string) ($names[$userId] ?? ''),
                manualSeconds: $manual[$userId] ?? 0,
                trackedSeconds: $seconds,
                share: $share = $this->share($manual[$userId] ?? 0, $seconds),
                isHighManual: $share > self::HIGH_MANUAL_SHARE,
                edits: $edits[$userId] ?? 0,
            ))
            ->sortBy([['share', 'desc'], ['name', 'asc']])
            ->all());

        return new ManualTimeSummaryDTO($rows, $this->totals($rows));
    }

    /** @return Collection<int, positive-int> */
    private function trackedSeconds(ReportQueryDTO $query): Collection
    {
        return TimeEntry::query()
            ->forPeopleBetween($query->peopleIds, $query->window->from, $query->window->to, $query->timeProjectIds())
            ->withoutPto()
            ->toBase()
            ->select('user_id')
            ->selectRaw('SUM(tracked_seconds) as tracked_seconds')
            ->groupBy('user_id')
            ->get()
            ->mapWithKeys(fn(object $row) => [(int) $row->user_id => (int) $row->tracked_seconds])
            ->filter(fn(int $seconds) => $seconds > 0);
    }

    /** @return array{manual: array<int, int>, edits: array<int, int>} */
    private function manualSecondsAndEdits(ReportQueryDTO $query): array
    {
        $entries = TimeEntry::withTrashed()
            ->forPeopleBetween($query->peopleIds, $query->window->from, $query->window->to, $query->timeProjectIds())
            ->withoutPto()
            ->select('id');

        $adjustments = TimeEntryAdjustment::query()
            ->whereIn('time_entry_id', $entries)
            ->with(['timeEntry' => fn($relation) => $relation->withTrashed()->select('id', 'user_id', 'tracked_seconds', 'deleted_at')])
            ->get(['id', 'time_entry_id', 'action', 'changes'])
            ->groupBy('time_entry_id');

        $manual = [];
        $edits  = [];

        foreach ($adjustments as $entryAdjustments) {
            /** @var TimeEntry $entry */
            $entry  = $entryAdjustments->first()->timeEntry;
            $userId = $entry->user_id;

            $edits[$userId]  = ($edits[$userId] ?? 0) + $entryAdjustments->count();
            $manual[$userId] = ($manual[$userId] ?? 0) + $this->manualSecondsOf($entry, $entryAdjustments);
        }

        return ['manual' => $manual, 'edits' => $edits];
    }

    /** @param Collection<int, TimeEntryAdjustment> $adjustments */
    private function manualSecondsOf(TimeEntry $entry, Collection $adjustments): int
    {
        if ($entry->trashed()) {
            return 0;
        }

        $addedByHand = $adjustments->contains(fn(TimeEntryAdjustment $adjustment) => $adjustment->action === TimeEntryAdjustmentAction::Created
            && !isset($adjustment->changes['after']['split_from']));

        if ($addedByHand) {
            return $entry->tracked_seconds;
        }

        return (int) $adjustments
            ->filter(fn(TimeEntryAdjustment $adjustment) => $adjustment->action === TimeEntryAdjustmentAction::Updated)
            ->sum(fn(TimeEntryAdjustment $adjustment) => max(
                0,
                $this->snapshotSeconds($adjustment->changes['after'] ?? []) - $this->snapshotSeconds($adjustment->changes['before'] ?? []),
            ));
    }

    /** @param array<string, mixed> $snapshot */
    private function snapshotSeconds(array $snapshot): int
    {
        if (!isset($snapshot['started_at'], $snapshot['ended_at'])) {
            return 0;
        }

        return (int) CarbonImmutable::parse($snapshot['started_at'])->diffInSeconds(CarbonImmutable::parse($snapshot['ended_at']));
    }

    private function share(int $manualSeconds, int $trackedSeconds): float
    {
        return round($manualSeconds / $trackedSeconds * 100, 1);
    }

    /**
     * @param list<ManualTimeRowDTO> $rows
     * @return array{manualSeconds: int, trackedSeconds: int, share: ?float, isHighManual: bool, edits: int}
     */
    private function totals(array $rows): array
    {
        $manual  = array_sum(array_map(fn(ManualTimeRowDTO $row) => $row->manualSeconds, $rows));
        $tracked = array_sum(array_map(fn(ManualTimeRowDTO $row) => $row->trackedSeconds, $rows));
        $share   = $tracked > 0 ? $this->share($manual, $tracked) : null;

        return [
            'manualSeconds'  => $manual,
            'trackedSeconds' => $tracked,
            'share'          => $share,
            'isHighManual'   => $share !== null && $share > self::HIGH_MANUAL_SHARE,
            'edits'          => array_sum(array_map(fn(ManualTimeRowDTO $row) => $row->edits, $rows)),
        ];
    }
}
