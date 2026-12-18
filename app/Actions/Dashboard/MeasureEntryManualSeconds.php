<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Enums\TimeEntryAdjustmentAction;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class MeasureEntryManualSeconds
{
    /**
     * @param  Collection<int, TimeEntry>           $entries
     * @param  Collection<int, TimeEntryAdjustment> $adjustments
     * @return array<int, int>
     */
    public function handle(Collection $entries, Collection $adjustments): array
    {
        $addedByHand = $this->addedByHand($adjustments);
        $byEntry     = $adjustments->groupBy('time_entry_id');
        $seconds     = [];

        foreach ($entries as $entry) {
            $seconds[$entry->id] = $this->manualSecondsOf($entry, $byEntry->get($entry->id, new Collection()), isset($addedByHand[$entry->id]));
        }

        return $seconds;
    }

    /** @param Collection<int, TimeEntryAdjustment> $adjustments */
    private function manualSecondsOf(TimeEntry $entry, Collection $adjustments, bool $addedByHand): int
    {
        if ($entry->trashed()) {
            return 0;
        }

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

    /**
     * @param  Collection<int, TimeEntryAdjustment> $adjustments
     * @return array<int, true>
     */
    private function addedByHand(Collection $adjustments): array
    {
        $origins = $this->origins($adjustments);
        $unknown = $this->unknownSources($origins);

        while ($unknown !== []) {
            $origins += $this->origins(
                TimeEntryAdjustment::query()
                    ->whereIn('time_entry_id', $unknown)
                    ->where('action', TimeEntryAdjustmentAction::Created)
                    ->get(['id', 'time_entry_id', 'action', 'changes']),
            ) + array_fill_keys($unknown, false);

            $unknown = $this->unknownSources($origins);
        }

        $addedByHand = [];

        foreach ($origins as $entryId => $origin) {
            $seen = [];

            while (is_int($origin) && !isset($seen[$origin])) {
                $seen[$origin] = true;
                $origin        = $origins[$origin];
            }

            if ($origin === true) {
                $addedByHand[$entryId] = true;
            }
        }

        return $addedByHand;
    }

    /**
     * @param  Collection<int, TimeEntryAdjustment> $adjustments
     * @return array<int, bool|int>
     */
    private function origins(Collection $adjustments): array
    {
        $origins = [];

        foreach ($adjustments as $adjustment) {
            if ($adjustment->action === TimeEntryAdjustmentAction::Created) {
                $origins[$adjustment->time_entry_id] = isset($adjustment->changes['after']['split_from'])
                    ? (int) $adjustment->changes['after']['split_from']
                    : true;
            }
        }

        return $origins;
    }

    /**
     * @param  array<int, bool|int> $origins
     * @return list<int>
     */
    private function unknownSources(array $origins): array
    {
        return array_values(array_diff(array_filter($origins, is_int(...)), array_keys($origins)));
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
