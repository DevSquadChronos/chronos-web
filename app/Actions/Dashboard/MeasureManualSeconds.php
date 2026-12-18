<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeasureManualSeconds
{
    public function __construct(private readonly MeasureEntryManualSeconds $measureEntryManualSeconds) {}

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
            ->get(['id', 'time_entry_id', 'action', 'changes']);

        $entrySeconds = $this->measureEntryManualSeconds->handle($adjustments->pluck('timeEntry')->unique('id'), $adjustments);

        $manual = [];
        $edits  = [];

        foreach ($adjustments->groupBy('time_entry_id') as $entryAdjustments) {
            /** @var TimeEntry $entry */
            $entry  = $entryAdjustments->first()->timeEntry;
            $userId = $entry->user_id;

            $edits[$userId]  = ($edits[$userId] ?? 0) + $entryAdjustments->count();
            $manual[$userId] = ($manual[$userId] ?? 0) + $entrySeconds[$entry->id];
        }

        return ['manual' => $manual, 'edits' => $edits];
    }
}
