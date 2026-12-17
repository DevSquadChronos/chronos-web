<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\Actions\Dashboard\MeasureManualSeconds;
use App\DTO\Reports\ManualTimeRowDTO;
use App\DTO\Reports\ManualTimeSummaryDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\Models\TimeEntry;
use App\Models\User;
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

    public function __construct(private readonly MeasureManualSeconds $measureManualSeconds) {}

    public function handle(ReportQueryDTO $query): ManualTimeSummaryDTO
    {
        $tracked                                 = $this->trackedSeconds($query);
        ['manual' => $manual, 'edits' => $edits] = $this->measureManualSeconds->handle($query->peopleIds, $query->window, $query->timeProjectIds());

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
