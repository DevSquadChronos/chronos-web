<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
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
        $entries   = $this->entries($query);
        $timezones = User::query()->whereKey($entries->keys()->all())->get(['id', 'timezone'])
            ->mapWithKeys(fn(User $user) => [$user->id => $user->resolvedTimezone()]);

        $over45h = $weekends = $lateNights = [];

        foreach ($entries as $userId => $personEntries) {
            $userId   = (int) $userId;
            $timezone = $timezones->get($userId, 'UTC');

            if ($this->exceedsWeeklyHours($personEntries, $timezone)) {
                $over45h[] = $userId;
            }

            if ($personEntries->contains(fn(array $entry) => $this->touchesWeekend($entry, $timezone))) {
                $weekends[] = $userId;
            }

            if ($this->worksLateRegularly($personEntries, $timezone)) {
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

    /** @param array{start: CarbonImmutable, end: CarbonImmutable, seconds: int} $entry */
    private function touchesWeekend(array $entry, string $timezone): bool
    {
        return $entry['start']->setTimezone($timezone)->isWeekend() || $entry['end']->setTimezone($timezone)->isWeekend();
    }

    /**
     * @param Collection<int, array{user_id: int, start: CarbonImmutable, end: CarbonImmutable, seconds: int}> $entries
     */
    private function exceedsWeeklyHours(Collection $entries, string $timezone): bool
    {
        return $entries
            ->groupBy(fn(array $entry) => $entry['start']->setTimezone($timezone)->format('o-W'))
            ->contains(fn(Collection $week) => $week->sum('seconds') > self::WEEKLY_HOURS_LIMIT * 3600);
    }

    /**
     * @param Collection<int, array{user_id: int, start: CarbonImmutable, end: CarbonImmutable, seconds: int}> $entries
     */
    private function worksLateRegularly(Collection $entries, string $timezone): bool
    {
        return $entries
            ->filter(function (array $entry) use ($timezone): bool {
                $lateMark = $this->nightOf($entry['start']->setTimezone($timezone))->setTime(self::LATE_HOUR, 0);

                return $entry['end']->setTimezone($timezone)->gt($lateMark);
            })
            ->map(fn(array $entry) => $this->nightOf($entry['start']->setTimezone($timezone)))
            ->unique(fn(CarbonImmutable $night) => $night->toDateString())
            ->countBy(fn(CarbonImmutable $night) => $night->format('o-W'))
            ->contains(fn(int $days) => $days >= self::LATE_DAYS_PER_WEEK);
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
