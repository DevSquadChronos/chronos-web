<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Enums\TimeEntrySource;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use Carbon\CarbonImmutable;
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
            ->oldest('started_at')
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
        return $this
            ->whereIn('user_id', $userIds)
            ->startedBetween($from, $to)
            ->when(!is_null($projectIds), fn(self $query) => $query->whereIn('project_id', $projectIds ?? []));
    }

    /**
     * Entries that start at or after $from and before $to, compared in the model's own date format (with milliseconds).
     */
    public function startedBetween(CarbonInterface $from, CarbonInterface $to): self
    {
        $format = $this->getModel()->getDateFormat();

        return $this
            ->where('started_at', '>=', $from->format($format))
            ->where('started_at', '<', $to->format($format));
    }

    /**
     * The member's PTO entries that start inside the local day beginning at $localDayStart.
     */
    public function ptoOnLocalDay(int $userId, CarbonImmutable $localDayStart): self
    {
        return $this
            ->forPeopleBetween([$userId], $localDayStart->utc(), $localDayStart->addDay()->utc())
            ->pto();
    }

    public function pto(): self
    {
        return $this->where('source', TimeEntrySource::Pto->value);
    }

    public function withoutPto(): self
    {
        return $this->where('source', '!=', TimeEntrySource::Pto->value);
    }

    /**
     * Entries that start inside the day, plus finished entries that started earlier and run past its start.
     *
     * With $keepUnassigned, entries that belong to no project (a PTO) stay in even when the projects are restricted.
     *
     * @param array<int, int> $userIds
     * @param ?array<int, int> $projectIds
     */
    public function touchingDay(array $userIds, CarbonInterface $from, CarbonInterface $to, ?array $projectIds = null, bool $keepUnassigned = false): self
    {
        $format = $this->getModel()->getDateFormat();

        return $this
            ->whereIn('user_id', $userIds)
            ->where(fn(self $query) => $query
                ->where(fn(self $started) => $started
                    ->where('started_at', '>=', $from->format($format))
                    ->where('started_at', '<', $to->format($format)))
                ->orWhere(fn(self $carried) => $carried
                    ->where('started_at', '<', $from->format($format))
                    ->where('ended_at', '>', $from->format($format))))
            ->when(!is_null($projectIds), fn(self $query) => $query->where(fn(self $scoped) => $scoped
                ->whereIn('project_id', $projectIds ?? [])
                ->when($keepUnassigned, fn(self $unassigned) => $unassigned->orWhereNull('project_id'))))
            ->oldest('started_at')
            ->orderBy('id');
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
