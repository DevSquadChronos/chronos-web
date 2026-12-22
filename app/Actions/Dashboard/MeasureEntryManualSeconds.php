<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Enums\TimeEntryAdjustmentAction;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use stdClass;

class MeasureEntryManualSeconds
{
    /**
     * @param  Collection<int, TimeEntry>|Collection<int, stdClass> $entries
     * @param  Collection<int, stdClass>                            $adjustments
     * @return array<int, int>
     */
    public function handle(Collection $entries, Collection $adjustments): array
    {
        $addedByHand  = $this->addedByHand($adjustments);
        $addedSeconds = $this->addedSeconds($adjustments);
        $seconds      = [];

        foreach ($entries as $entry) {
            $seconds[$entry->id] = match (true) {
                $entry->deleted_at !== null     => 0,
                isset($addedByHand[$entry->id]) => $entry->tracked_seconds,
                default                         => min($addedSeconds[$entry->id] ?? 0, $entry->tracked_seconds),
            };
        }

        return $seconds;
    }

    /**
     * @param  Collection<int, stdClass> $adjustments
     * @return array<int, int>
     */
    private function addedSeconds(Collection $adjustments): array
    {
        $added = [];

        foreach ($adjustments as $adjustment) {
            if ($adjustment->action !== TimeEntryAdjustmentAction::Updated->value) {
                continue;
            }

            $changes = $this->changes($adjustment);
            $grownBy = $this->snapshotSeconds($changes['after'] ?? []) - $this->snapshotSeconds($changes['before'] ?? []);

            $added[$adjustment->time_entry_id] = ($added[$adjustment->time_entry_id] ?? 0) + max(0, $grownBy);
        }

        return $added;
    }

    /**
     * @param  Collection<int, stdClass> $adjustments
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
                    ->toBase()
                    ->get(['time_entry_id', 'action', 'changes']),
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
     * @param  Collection<int, stdClass> $adjustments
     * @return array<int, bool|int>
     */
    private function origins(Collection $adjustments): array
    {
        $origins = [];

        foreach ($adjustments as $adjustment) {
            if ($adjustment->action === TimeEntryAdjustmentAction::Created->value) {
                $splitFrom = $this->changes($adjustment)['after']['split_from'] ?? null;

                $origins[$adjustment->time_entry_id] = $splitFrom === null ? true : (int) $splitFrom;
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

    /** @return array<string, array<string, mixed>> */
    private function changes(stdClass $adjustment): array
    {
        return json_decode($adjustment->changes ?? '', true) ?? [];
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
