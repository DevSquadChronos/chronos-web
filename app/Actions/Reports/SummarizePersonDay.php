<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Reports\TodayRowDTO;
use App\Enums\TodayStatus;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class SummarizePersonDay
{
    public const int STANDARD_DAY_SECONDS = 8 * 3600;

    /**
     * @param  Collection<int, TimeEntry>  $entries  entries that start on the person's local day, plus finished ones carried over from the day before
     * @param  array<int, int>  $unsyncedSeconds  unsynced seconds by running entry id
     * @param  array<int, list<array{startedAt: string, endedAt: string}>>  $manualSpans
     * @param  int  $expectedSeconds  hours the person is expected to work today, what PTO has to cover to be a full day off
     */
    public function handle(User $member, Collection $entries, array $unsyncedSeconds, array $manualSpans, CarbonImmutable $now, int $expectedSeconds): TodayRowDTO
    {
        $timezone = $member->resolvedTimezone();
        $dayStart = $now->setTimezone($timezone)->startOfDay();

        $counted = $entries
            ->filter(fn(TimeEntry $entry): bool => CarbonImmutable::instance($entry->started_at)->greaterThanOrEqualTo($dayStart))
            ->values();

        $tracked = $counted
            ->reject(fn(TimeEntry $entry): bool => $entry->isPto() || $entry->hasNoCountedTime())
            ->values();

        $workedSeconds = (int) $counted->sum(fn(TimeEntry $entry): int => $entry->tracked_seconds + ($unsyncedSeconds[$entry->id] ?? 0));

        $status = $this->statusOf($tracked, $entries, $expectedSeconds);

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
            bands: $this->bands($entries, $manualSpans, $dayStart, $now),
        );
    }

    /**
     * Time off only when PTO covers the whole expected day: a few hours of PTO is still a working day.
     *
     * @param  Collection<int, TimeEntry>  $tracked
     * @param  Collection<int, TimeEntry>  $all
     */
    private function statusOf(Collection $tracked, Collection $all, int $expectedSeconds): TodayStatus
    {
        $ptoEntries = $all->filter(fn(TimeEntry $entry): bool => $entry->isPto());

        return match (true) {
            $tracked->contains(fn(TimeEntry $entry): bool => $entry->isRunning())                      => TodayStatus::Working,
            $tracked->isNotEmpty()                                                                     => TodayStatus::Paused,
            $ptoEntries->isNotEmpty() && (int) $ptoEntries->sum('tracked_seconds') >= $expectedSeconds => TodayStatus::TimeOff,
            default                                                                                    => TodayStatus::NotStarted,
        };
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
     * @param  array<int, list<array{startedAt: string, endedAt: string}>>  $manualSpans
     * @return list<array{startedAt: CarbonImmutable, endedAt: CarbonImmutable, label: string, isPto: bool, manualSpans: list<array{startedAt: string, endedAt: string}>}>
     */
    private function bands(Collection $entries, array $manualSpans, CarbonImmutable $dayStart, CarbonImmutable $now): array
    {
        $windowStart = $dayStart;
        $windowEnd   = $dayStart->addDay();
        $bands       = [];

        foreach ($entries as $entry) {
            $startedAt = CarbonImmutable::instance($entry->started_at)->max($windowStart);
            $endedAt   = ($entry->ended_at === null ? $now : CarbonImmutable::instance($entry->ended_at))->min($windowEnd);

            if ($entry->hasNoCountedTime() || $endedAt->lessThanOrEqualTo($startedAt)) {
                continue;
            }

            $bands[] = [
                'startedAt'   => $startedAt,
                'endedAt'     => $endedAt,
                'label'       => $entry->project->name ?? __('PTO'),
                'isPto'       => $entry->isPto(),
                'manualSpans' => $manualSpans[$entry->id] ?? [],
            ];
        }

        return $bands;
    }
}
