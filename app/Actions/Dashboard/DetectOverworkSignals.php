<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\Enums\OverworkSignal;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class DetectOverworkSignals
{
    private const int WEEKLY_HOURS_LIMIT = 45;

    private const int LATE_HOUR = 21;

    private const int LATE_NIGHT_END_HOUR = 5;

    private const int LATE_DAYS_PER_WEEK = 3;

    public function __construct(private readonly ResolveMemberRoles $resolveMemberRoles) {}

    /** @return array<string, mixed> */
    public function handle(CompanyDashboardQueryDTO $query): array
    {
        [$entries, $timezones] = $this->entriesWithTimezones($query);

        $over45h = $weekends = $lateNights = [];

        foreach ($entries as $userId => $personEntries) {
            $userId   = (int) $userId;
            $timezone = $timezones->get($userId, 'UTC');

            if ($this->peakWeeklySeconds($personEntries, $timezone) > self::WEEKLY_HOURS_LIMIT * 3600) {
                $over45h[] = $userId;
            }

            if ($this->weekendDayCount($personEntries, $timezone) > 0) {
                $weekends[] = $userId;
            }

            if ($this->lateNightPeakDays($personEntries, $timezone) >= self::LATE_DAYS_PER_WEEK) {
                $lateNights[] = $userId;
            }
        }

        return [
            'over45h'    => count($over45h),
            'weekends'   => count($weekends),
            'lateNights' => count($lateNights),
            'byTeam'     => $this->byTeam($query, array_values(array_unique([...$over45h, ...$weekends, ...$lateNights]))),
        ];
    }

    /**
     * Users flagged for one signal, each with its severity and display value, strongest first. The caller
     * attaches names and breaks severity ties by name.
     *
     * @return list<array{user_id: int, severity: int, value: string}>
     */
    public function usersFor(CompanyDashboardQueryDTO $query, OverworkSignal $signal): array
    {
        [$entries, $timezones] = $this->entriesWithTimezones($query);

        $flagged = [];

        foreach ($entries as $userId => $personEntries) {
            $userId   = (int) $userId;
            $timezone = $timezones->get($userId, 'UTC');

            [$severity, $value] = $this->measureSignal($personEntries, $timezone, $signal);

            if ($severity > 0) {
                $flagged[] = ['user_id' => $userId, 'severity' => $severity, 'value' => $value];
            }
        }

        usort($flagged, fn(array $a, array $b) => $b['severity'] <=> $a['severity'] ?: $a['user_id'] <=> $b['user_id']);

        return array_map(fn(array $row) => ['user_id' => $row['user_id'], 'severity' => $row['severity'], 'value' => $row['value']], $flagged);
    }

    /**
     * @param Collection<int, array{user_id: int, start: CarbonImmutable, end: CarbonImmutable, seconds: int}> $entries
     *
     * @return array{0: int, 1: string} severity (0 = not flagged) and display value
     */
    private function measureSignal(Collection $entries, string $timezone, OverworkSignal $signal): array
    {
        return match ($signal) {
            OverworkSignal::Over45h => (function () use ($entries, $timezone): array {
                $seconds = $this->peakWeeklySeconds($entries, $timezone);
                $hours   = (int) round($seconds / 3600);

                return $seconds > self::WEEKLY_HOURS_LIMIT * 3600 ? [$seconds, __(':hours in a week', ['hours' => "{$hours}h"])] : [0, ''];
            })(),
            OverworkSignal::Weekends => (function () use ($entries, $timezone): array {
                $days = $this->weekendDayCount($entries, $timezone);

                return $days > 0 ? [$days, trans_choice('{1} :count weekend day|[2,*] :count weekend days', $days, ['count' => $days])] : [0, ''];
            })(),
            OverworkSignal::LateNights => (function () use ($entries, $timezone): array {
                $days = $this->lateNightPeakDays($entries, $timezone);

                return $days >= self::LATE_DAYS_PER_WEEK ? [$days, __(':count late nights in a week', ['count' => $days])] : [0, ''];
            })(),
        };
    }

    /**
     * @return array{0: Collection<int|string, Collection<int, array{user_id: int, start: CarbonImmutable, end: CarbonImmutable, seconds: int}>>, 1: Collection<int, string>}
     */
    private function entriesWithTimezones(CompanyDashboardQueryDTO $query): array
    {
        $entries   = $this->entries($query);
        $timezones = User::query()->whereKey($entries->keys()->all())->get(['id', 'timezone'])
            ->mapWithKeys(fn(User $user) => [$user->id => $user->resolvedTimezone()]);

        return [$entries, $timezones];
    }

    /** @return Collection<int|string, Collection<int, array{user_id: int, start: CarbonImmutable, end: CarbonImmutable, seconds: int}>> */
    private function entries(CompanyDashboardQueryDTO $query): Collection
    {
        $now = CarbonImmutable::now();

        return TimeEntry::query()
            ->forPeopleBetween($query->userIds, $query->window->from, $query->window->to)
            ->withoutPto()
            ->get(['user_id', 'started_at', 'ended_at', 'tracked_seconds'])
            ->map(function (TimeEntry $entry) use ($now): array {
                $start = CarbonImmutable::instance($entry->started_at);
                $end   = $entry->ended_at !== null ? CarbonImmutable::instance($entry->ended_at) : $now;

                return [
                    'user_id' => $entry->user_id,
                    'start'   => $start,
                    'end'     => $end,
                    'seconds' => $entry->ended_at !== null ? $entry->tracked_seconds : max(0, (int) $start->diffInSeconds($end)),
                ];
            })
            ->groupBy('user_id');
    }

    /**
     * Highest single-week tracked total, in seconds.
     *
     * @param Collection<int, array{user_id: int, start: CarbonImmutable, end: CarbonImmutable, seconds: int}> $entries
     */
    private function peakWeeklySeconds(Collection $entries, string $timezone): int
    {
        return (int) $entries
            ->groupBy(fn(array $entry) => $entry['start']->setTimezone($timezone)->format('o-W'))
            ->map(fn(Collection $week) => $week->sum('seconds'))
            ->max();
    }

    /**
     * Distinct local weekend dates the person touched.
     *
     * @param Collection<int, array{user_id: int, start: CarbonImmutable, end: CarbonImmutable, seconds: int}> $entries
     */
    private function weekendDayCount(Collection $entries, string $timezone): int
    {
        return $entries
            ->flatMap(function (array $entry) use ($timezone): array {
                $start = $entry['start']->setTimezone($timezone);
                $end   = $entry['end']->setTimezone($timezone);

                return collect([$start, $end])
                    ->filter(fn(CarbonImmutable $moment) => $moment->isWeekend())
                    ->map(fn(CarbonImmutable $moment) => $moment->toDateString())
                    ->all();
            })
            ->unique()
            ->count();
    }

    /**
     * Highest number of distinct late-night days within any single week.
     *
     * @param Collection<int, array{user_id: int, start: CarbonImmutable, end: CarbonImmutable, seconds: int}> $entries
     */
    private function lateNightPeakDays(Collection $entries, string $timezone): int
    {
        return (int) $entries
            ->filter(function (array $entry) use ($timezone): bool {
                $lateMark = $this->nightOf($entry['start']->setTimezone($timezone))->setTime(self::LATE_HOUR, 0);

                return $entry['end']->setTimezone($timezone)->gt($lateMark);
            })
            ->map(fn(array $entry) => $this->nightOf($entry['start']->setTimezone($timezone)))
            ->unique(fn(CarbonImmutable $night) => $night->toDateString())
            ->countBy(fn(CarbonImmutable $night) => $night->format('o-W'))
            ->max();
    }

    /**
     * Work started before 05:00 belongs to the previous evening's night.
     */
    private function nightOf(CarbonImmutable $localStart): CarbonImmutable
    {
        return $localStart->hour < self::LATE_NIGHT_END_HOUR ? $localStart->subDay() : $localStart;
    }

    /**
     * @param list<int> $flagged
     *
     * @return array<int, array{slug: string, name: string, people: int}>
     */
    private function byTeam(CompanyDashboardQueryDTO $query, array $flagged): array
    {
        $roles = $this->resolveMemberRoles->handle($query->organization, $flagged);

        return collect($roles)
            ->groupBy('slug')
            ->map(fn(Collection $members, string $slug) => ['slug' => $slug, 'name' => (string) $members->first()['name'], 'people' => $members->count()])
            ->sortBy([['people', 'desc'], ['name', 'asc']])
            ->values()
            ->all();
    }
}
