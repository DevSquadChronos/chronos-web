<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Reports\TodayRowDTO;
use App\Enums\TimeEntrySource;
use App\Enums\TodayStatus;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class SummarizePersonDay
{
    public const int STANDARD_DAY_SECONDS = 8 * 3600;

    private const int WINDOW_START_HOUR = 7;

    private const int WINDOW_END_HOUR = 20;

    /**
     * @param  Collection<int, TimeEntry>  $entries  entries that start on the person's local day, plus finished ones carried over from the day before
     * @param  array<int, int>  $unsyncedSeconds  unsynced seconds by running entry id
     */
    public function handle(User $member, Collection $entries, array $unsyncedSeconds, CarbonImmutable $now): TodayRowDTO
    {
        $timezone = $member->resolvedTimezone();
        $dayStart = $now->setTimezone($timezone)->startOfDay();

        $counted = $entries
            ->filter(fn(TimeEntry $entry): bool => CarbonImmutable::instance($entry->started_at)->greaterThanOrEqualTo($dayStart))
            ->values();

        $tracked = $counted
            ->reject(fn(TimeEntry $entry): bool => $entry->source === TimeEntrySource::Pto)
            ->values();

        $workedSeconds = (int) $counted->sum(fn(TimeEntry $entry): int => $entry->tracked_seconds + ($unsyncedSeconds[$entry->id] ?? 0));

        $status = $this->statusOf($tracked, $entries);

        $first = $tracked->first();

        return new TodayRowDTO(
            userId: $member->id,
            name: $member->name,
            avatar: $member->avatar,
            timezone: $timezone,
            date: $dayStart->toDateString(),
            status: $status,
            pausedSince: $status === TodayStatus::Paused ? $this->lastEnd($tracked) : null,
            workedSeconds: $workedSeconds,
            startedAt: $first instanceof TimeEntry ? CarbonImmutable::instance($first->started_at) : null,
            expectedEndAt: $first instanceof TimeEntry
                ? CarbonImmutable::instance($first->started_at)->addSeconds(self::STANDARD_DAY_SECONDS + $this->breakSeconds($tracked, $status, $now))
                : null,
            leftSeconds: max(0, self::STANDARD_DAY_SECONDS - $workedSeconds),
            bands: $this->bands($entries, $dayStart, $now),
        );
    }

    /**
     * @param  Collection<int, TimeEntry>  $tracked
     * @param  Collection<int, TimeEntry>  $all
     */
    private function statusOf(Collection $tracked, Collection $all): TodayStatus
    {
        if ($tracked->contains(fn(TimeEntry $entry): bool => $entry->isRunning())) {
            return TodayStatus::Working;
        }

        if ($tracked->isNotEmpty()) {
            return TodayStatus::Paused;
        }

        if ($all->contains(fn(TimeEntry $entry): bool => $entry->source === TimeEntrySource::Pto)) {
            return TodayStatus::TimeOff;
        }

        return TodayStatus::NotStarted;
    }

    /**
     * The gaps between consecutive entries, plus the pause in progress when nothing is running.
     *
     * @param  Collection<int, TimeEntry>  $tracked
     */
    private function breakSeconds(Collection $tracked, TodayStatus $status, CarbonImmutable $now): int
    {
        $breakSeconds = 0;
        $coveredUntil = null;

        foreach ($tracked->sortBy('started_at') as $entry) {
            $startedAt = CarbonImmutable::instance($entry->started_at);
            $endedAt   = $entry->ended_at === null ? $now : CarbonImmutable::instance($entry->ended_at);

            if ($coveredUntil instanceof CarbonImmutable && $startedAt->greaterThan($coveredUntil)) {
                $breakSeconds += (int) $coveredUntil->diffInSeconds($startedAt, true);
            }

            if (!$coveredUntil instanceof CarbonImmutable || $endedAt->greaterThan($coveredUntil)) {
                $coveredUntil = $endedAt;
            }
        }

        if ($status === TodayStatus::Paused && $coveredUntil instanceof CarbonImmutable && $now->greaterThan($coveredUntil)) {
            $breakSeconds += (int) $coveredUntil->diffInSeconds($now, true);
        }

        return $breakSeconds;
    }

    /** @param  Collection<int, TimeEntry>  $tracked */
    private function lastEnd(Collection $tracked): ?CarbonImmutable
    {
        $ends = $tracked
            ->map(fn(TimeEntry $entry): ?CarbonImmutable => $entry->ended_at === null ? null : CarbonImmutable::instance($entry->ended_at))
            ->filter()
            ->sortDesc()
            ->values();

        return $ends->first();
    }

    /**
     * @param  Collection<int, TimeEntry>  $entries
     * @return list<array{startedAt: CarbonImmutable, endedAt: CarbonImmutable, label: string}>
     */
    private function bands(Collection $entries, CarbonImmutable $dayStart, CarbonImmutable $now): array
    {
        $windowStart = $dayStart->setTime(self::WINDOW_START_HOUR, 0);
        $windowEnd   = $dayStart->setTime(self::WINDOW_END_HOUR, 0);
        $bands       = [];

        foreach ($entries as $entry) {
            $startedAt = CarbonImmutable::instance($entry->started_at)->max($windowStart);
            $endedAt   = ($entry->ended_at === null ? $now : CarbonImmutable::instance($entry->ended_at))->min($windowEnd);

            if ($endedAt->lessThanOrEqualTo($startedAt)) {
                continue;
            }

            $bands[] = [
                'startedAt' => $startedAt,
                'endedAt'   => $endedAt,
                'label'     => $entry->project->name ?? __('PTO'),
            ];
        }

        return $bands;
    }
}
