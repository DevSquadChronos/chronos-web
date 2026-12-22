<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;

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
            ->select('id', 'user_id', 'tracked_seconds', 'deleted_at');

        $adjustments = TimeEntryAdjustment::query()
            ->joinSub($entries, 'entries', 'entries.id', '=', 'time_entry_adjustments.time_entry_id')
            ->toBase()
            ->get(['entries.id', 'entries.user_id', 'tracked_seconds', 'deleted_at', 'time_entry_id', 'action', 'changes']);

        $edited = $adjustments->keyBy('id');
        $manual = [];

        foreach ($this->measureEntryManualSeconds->handle($edited, $adjustments) as $entryId => $seconds) {
            $userId          = (int) $edited[$entryId]->user_id;
            $manual[$userId] = ($manual[$userId] ?? 0) + $seconds;
        }

        return ['manual' => $manual, 'edits' => $adjustments->countBy('user_id')->all()];
    }
}
