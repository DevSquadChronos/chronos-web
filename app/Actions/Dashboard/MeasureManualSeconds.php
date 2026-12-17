<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\TimeEntryAdjustmentAction;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class MeasureManualSeconds
{
    /**
     * @param array<int, int> $userIds
     * @param ?array<int, int> $projectIds
     *
     * @return array{manual: array<int, int>, edits: array<int, int>}
     */
    public function handle(array $userIds, DashboardWindowDTO $window, ?array $projectIds): array
    {
        if ($userIds === []) {
            return ['manual' => [], 'edits' => []];
        }

        $entries = TimeEntry::withTrashed()
            ->forPeopleBetween($userIds, $window->from, $window->to, $projectIds)
            ->withoutPto()
            ->select('id');

        $adjustments = TimeEntryAdjustment::query()
            ->whereIn('time_entry_id', $entries)
            ->with(['timeEntry' => fn(BelongsTo $relation) => $relation->withTrashed()->select('id', 'user_id', 'tracked_seconds', 'deleted_at')])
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

        $addedSeconds = (int) $adjustments
            ->filter(fn(TimeEntryAdjustment $adjustment) => $adjustment->action === TimeEntryAdjustmentAction::Updated)
            ->sum(fn(TimeEntryAdjustment $adjustment) => max(
                0,
                $this->snapshotSeconds($adjustment->changes['after'] ?? []) - $this->snapshotSeconds($adjustment->changes['before'] ?? []),
            ));

        return min($addedSeconds, $entry->tracked_seconds);
    }

    /** @param array<string, mixed> $snapshot */
    private function snapshotSeconds(array $snapshot): int
    {
        if (!isset($snapshot['started_at'], $snapshot['ended_at'])) {
            return 0;
        }

        return (int) CarbonImmutable::parse($snapshot['started_at'])->diffInSeconds(CarbonImmutable::parse($snapshot['ended_at']));
    }
}
