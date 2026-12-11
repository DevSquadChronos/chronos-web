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
            $userId        = (int) $userId;
            $personEntries = $this->localized($personEntries, $timezones->get($userId, 'UTC'));

            if ($this->peakWeeklySeconds($personEntries) > self::WEEKLY_HOURS_LIMIT * 3600) {
                $over45h[] = $userId;
            }

            if ($this->weekendDayCount($personEntries) > 0) {
                $weekends[] = $userId;
            }

            if ($this->lateNightPeakDays($personEntries) >= self::LATE_DAYS_PER_WEEK) {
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
            $userId             = (int) $userId;
            [$severity, $value] = $this->measureSignal($this->localized($personEntries, $timezones->get($userId, 'UTC')), $signal);

            if ($severity > 0) {
                $flagged[] = ['user_id' => $userId, 'severity' => $severity, 'value' => $value];
            }
        }

        usort($flagged, fn(array $a, array $b) => $b['severity'] <=> $a['severity'] ?: $a['user_id'] <=> $b['user_id']);

        return $flagged;
    }

    /**
     * @param Collection<int, array{user_id: int, start: CarbonImmutable, end: CarbonImmutable, seconds: int}> $entries entries already in the person's local timezone
     *
     * @return array{0: int, 1: string} severity (0 = not flagged) and display value
     */
    private function measureSignal(Collection $entries, OverworkSignal $signal): array
    {
        return match ($signal) {
            OverworkSignal::Over45h    => $this->measureOver45h($entries),
            OverworkSignal::Weekends   => $this->measureWeekends($entries),
            OverworkSignal::LateNights => $this->measureLateNights($entries),
        };
    }

    /**
     * @param Collection<int, array{user_id: int, start: CarbonImmutable, end: CarbonImmutable, seconds: int}> $entries
     *
     * @return array{0: int, 1: string}
     */
    private function measureOver45h(Collection $entries): array
    {
        $seconds = $this->peakWeeklySeconds($entries);
        $hours   = (int) round($seconds / 3600);

        return $seconds > self::WEEKLY_HOURS_LIMIT * 3600 ? [$seconds, __(':hours in a week', ['hours' => "{$hours}h"])] : [0, ''];
    }

    /**
     * @param Collection<int, array{user_id: int, start: CarbonImmutable, end: CarbonImmutable, seconds: int}> $entries
     *
     * @return array{0: int, 1: string}
     */
    private function measureWeekends(Collection $entries): array
    {
        $days = $this->weekendDayCount($entries);

        return $days > 0 ? [$days, trans_choice('{1} :count weekend day|[2,*] :count weekend days', $days, ['count' => $days])] : [0, ''];
    }

    /**
     * @param Collection<int, array{user_id: int, start: CarbonImmutable, end: CarbonImmutable, seconds: int}> $entries
     *
     * @return array{0: int, 1: string}
     */
    private function measureLateNights(Collection $entries): array
    {
        $days = $this->lateNightPeakDays($entries);

        return $days >= self::LATE_DAYS_PER_WEEK ? [$days, __(':count late nights in a week', ['count' => $days])] : [0, ''];
    }

    /**
     * Re-expresses every entry's start and end in the person's timezone once, so the measures do not repeat it.
     *
     * @param Collection<int, array{user_id: int, start: CarbonImmutable, end: CarbonImmutable, seconds: int}> $entries
     *
     * @return Collection<int, array{user_id: int, start: CarbonImmutable, end: CarbonImmutable, seconds: int}>
     */
    private function localized(Collection $entries, string $timezone): Collection
    {
        return $entries->map(fn(array $entry) => [
            ...$entry,
            'start' => $entry['start']->setTimezone($timezone),
            'end'   => $entry['end']->setTimezone($timezone),
        ]);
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
     * Highest single-week tracked total, in seconds. Entries are in the person's local timezone.
     *
     * @param Collection<int, array{user_id: int, start: CarbonImmutable, end: CarbonImmutable, seconds: int}> $entries
     */
    private function peakWeeklySeconds(Collection $entries): int
    {
        return (int) $entries
            ->groupBy(fn(array $entry) => $entry['start']->format('o-W'))
            ->map(fn(Collection $week) => $week->sum('seconds'))
            ->max();
    }

    /**
     * Distinct local weekend dates the person touched.
     *
     * @param Collection<int, array{user_id: int, start: CarbonImmutable, end: CarbonImmutable, seconds: int}> $entries
     */
    private function weekendDayCount(Collection $entries): int
    {
        return $entries
            ->flatMap(fn(array $entry) => collect([$entry['start'], $entry['end']])
                ->filter(fn(CarbonImmutable $moment) => $moment->isWeekend())
                ->map(fn(CarbonImmutable $moment) => $moment->toDateString())
                ->all())
            ->unique()
            ->count();
    }

    /**
     * Highest number of distinct late-night days within any single week.
     *
     * @param Collection<int, array{user_id: int, start: CarbonImmutable, end: CarbonImmutable, seconds: int}> $entries
     */
    private function lateNightPeakDays(Collection $entries): int
    {
        return (int) $entries
            ->filter(fn(array $entry): bool => $entry['end']->gt($this->nightOf($entry['start'])->setTime(self::LATE_HOUR, 0)))
            ->map(fn(array $entry) => $this->nightOf($entry['start']))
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
