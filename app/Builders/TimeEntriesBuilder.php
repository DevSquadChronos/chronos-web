<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<TimeEntry>
 */
class TimeEntriesBuilder extends Builder
{
    public function forMemberDay(int $userId, CarbonInterface $from, CarbonInterface $to): self
    {
        return $this
            ->where('user_id', $userId)
            ->where('started_at', '>=', $from->format($this->getModel()->getDateFormat()))
            ->where('started_at', '<', $to->format($this->getModel()->getDateFormat()))
            ->orderBy('started_at')
            ->orderBy('id');
    }

    public function carriedInto(int $userId, CarbonInterface $from, CarbonInterface $to): self
    {
        $format = $this->getModel()->getDateFormat();

        return $this
            ->where('user_id', $userId)
            ->where('started_at', '<', $from->format($format))
            ->where('ended_at', '>', $from->format($format))
            ->where('ended_at', '<=', $to->format($format))
            ->orderByDesc('ended_at');
    }

    /**
     * @param array<int, int> $userIds
     * @param ?array<int, int> $projectIds
     */
    public function forPeopleBetween(array $userIds, CarbonInterface $from, CarbonInterface $to, ?array $projectIds = null): self
    {
        $format = $this->getModel()->getDateFormat();

        return $this
            ->whereIn('user_id', $userIds)
            ->where('started_at', '>=', $from->format($format))
            ->where('started_at', '<', $to->format($format))
            ->when($projectIds !== null, fn(self $query) => $query->whereIn('project_id', $projectIds ?? []));
    }

    public function withLatestAdjustment(): self
    {
        $latest = fn(string $column) => TimeEntryAdjustment::query()
            ->select($column)
            ->whereColumn('time_entry_adjustments.time_entry_id', 'time_entries.id')
            ->latest('id')
            ->limit(1);

        return $this->select('time_entries.*')->addSelect([
            'latest_adjustment_reason'  => $latest('reason'),
            'latest_adjustment_user_id' => $latest('user_id'),
        ]);
    }

    public function overlapping(CarbonInterface $startedAt, CarbonInterface $endedAt): self
    {
        $format = $this->getModel()->getDateFormat();

        return $this
            ->where('started_at', '<', $endedAt->format($format))
            ->where(function (self $query) use ($startedAt, $format): void {
                $query
                    ->whereNull('ended_at')
                    ->orWhere('ended_at', '>', $startedAt->format($format));
            });
    }
}
