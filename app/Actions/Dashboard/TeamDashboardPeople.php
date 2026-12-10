<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\DTO\Dashboard\TeamDashboardQueryDTO;
use App\DTO\Dashboard\TeamPersonStatsDTO;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class TeamDashboardPeople
{
    public const int IDLE_ALERT_PERCENT = 30;

    public function __construct(
        private readonly MeasureTrackedTime $measureTrackedTime,
        private readonly ResolveWorkingNow $resolveWorkingNow,
    ) {}

    /**
     * @param bool $withIdle Skips the activity measurement when false; idleSeconds and meetingSeconds are then 0.
     *
     * @return Collection<int, TeamPersonStatsDTO>
     */
    public function stats(TeamDashboardQueryDTO $query, bool $withIdle = true): Collection
    {
        return once(fn() => $this->resolveStats($query, $withIdle));
    }

    /** @return array{trackedSeconds: int, manualSeconds: int, idleSeconds: int, meetingSeconds: int, peopleCount: int, workingNowCount: int} */
    public function summary(TeamDashboardQueryDTO $query): array
    {
        $summary = [
            'trackedSeconds'  => 0,
            'manualSeconds'   => 0,
            'idleSeconds'     => 0,
            'meetingSeconds'  => 0,
            'peopleCount'     => count($query->peopleIds),
            'workingNowCount' => 0,
        ];

        foreach ($this->stats($query) as $person) {
            $summary['trackedSeconds'] += $person->trackedSeconds;
            $summary['manualSeconds'] += $person->manualSeconds;
            $summary['idleSeconds'] += $person->idleSeconds;
            $summary['meetingSeconds'] += $person->meetingSeconds;
            $summary['workingNowCount'] += $person->isWorkingNow ? 1 : 0;
        }

        return $summary;
    }

    /** @return array{rows: array<int, array{userId: int, name: string, avatar: ?string, isDeactivated: bool, isWorkingNow: bool, trackedSeconds: int, manualSeconds: int, idleSeconds: int, meetingSeconds: int, daysAbsent: int}>} */
    public function comparePeople(TeamDashboardQueryDTO $query): array
    {
        return ['rows' => $this->stats($query)->map(fn(TeamPersonStatsDTO $person) => $person->toArray())->all()];
    }

    /**
     * @return array{alerts: array<int, array{type: 'idle', userId: int, name: string, idlePercent: int, idleSeconds: int}|array{type: 'absent', days: int, names: array<int, string>}>}
     */
    public function alerts(TeamDashboardQueryDTO $query): array
    {
        $stats  = $this->stats($query);
        $alerts = [];

        $idlest = $stats
            ->filter(fn(TeamPersonStatsDTO $person) => $person->trackedSeconds > 0)
            ->sort(fn(TeamPersonStatsDTO $a, TeamPersonStatsDTO $b) => $b->idleSeconds * $a->trackedSeconds <=> $a->idleSeconds * $b->trackedSeconds ?: $a->name <=> $b->name)
            ->first();

        if ($idlest instanceof TeamPersonStatsDTO && $idlest->idleSeconds * 100 >= self::IDLE_ALERT_PERCENT * $idlest->trackedSeconds) {
            $alerts[] = [
                'type'        => 'idle',
                'userId'      => $idlest->userId,
                'name'        => $idlest->name,
                'idlePercent' => (int) round($idlest->idleSeconds / $idlest->trackedSeconds * 100),
                'idleSeconds' => $idlest->idleSeconds,
            ];
        }

        $absent = $stats->filter(fn(TeamPersonStatsDTO $person) => $person->daysAbsent > 0);

        if ($absent->isNotEmpty()) {
            $alerts[] = [
                'type'  => 'absent',
                'days'  => (int) $absent->sum('daysAbsent'),
                'names' => $absent->pluck('name')->sort()->values()->all(),
            ];
        }

        return ['alerts' => $alerts];
    }

    /** @return Collection<int, TeamPersonStatsDTO> */
    private function resolveStats(TeamDashboardQueryDTO $query, bool $withIdle): Collection
    {
        if ($query->peopleIds === []) {
            return collect();
        }

        /** @var Organization $organization */
        $organization = tenant();

        $measured   = $this->measureTrackedTime->perPerson($query->peopleIds, $query->window, $query->timeProjectIds, withActivity: $withIdle);
        $workingNow = $this->resolveWorkingNow->handle($query->peopleIds);
        $workdays   = $query->window->endedWorkdays();
        $workedDays = $this->workedDays($query->peopleIds, $workdays);

        return $organization->users()
            ->whereIn('users.id', $query->peopleIds)
            ->orderBy('name')
            ->get(['users.id', 'users.name', 'users.avatar', 'users.avatar_path'])
            ->map(function (User $person) use ($measured, $workingNow, $workdays, $workedDays, $query) {
                /** @var OrganizationUser $membership */
                $membership = $person->pivot;

                return new TeamPersonStatsDTO(
                    userId: $person->id,
                    name: $person->name,
                    avatar: $person->avatar,
                    isDeactivated: $membership->isDeactivated(),
                    isWorkingNow: in_array($person->id, $workingNow, true),
                    trackedSeconds: $measured[$person->id]['trackedSeconds'],
                    manualSeconds: $measured[$person->id]['manualSeconds'],
                    idleSeconds: $measured[$person->id]['idleSeconds'],
                    meetingSeconds: $measured[$person->id]['meetingSeconds'],
                    daysAbsent: $this->daysAbsent($workdays, $workedDays[$person->id] ?? [], $membership->created_at?->setTimezone($query->window->timezone)->toDateString()),
                );
            })
            ->values();
    }

    /**
     * @param array<int, int> $userIds
     * @param array<int, array{date: string, from: CarbonImmutable, to: CarbonImmutable}> $workdays
     * @return array<int, array<string, int>> Workday dates per user id, as array keys.
     */
    private function workedDays(array $userIds, array $workdays): array
    {
        if ($workdays === []) {
            return [];
        }

        [$workdayCase, $bindings] = DashboardWindowDTO::dayCase($workdays, 'started_at', new TimeEntry()->getDateFormat());

        /** @var array<int, array<string, int>> $workedDays */
        $workedDays = TimeEntry::query()
            ->forPeopleBetween($userIds, $workdays[0]['from'], array_last($workdays)['to'])
            ->where('tracked_seconds', '>', 0)
            ->toBase()
            ->selectRaw("user_id, {$workdayCase} as workday", $bindings)
            ->groupBy('user_id', 'workday')
            ->get()
            ->filter(fn(object $row) => $row->workday !== null)
            ->groupBy(fn(object $row) => (int) $row->user_id)
            ->map(fn(Collection $rows) => array_flip($rows->pluck('workday')->all()))
            ->all();

        return $workedDays;
    }

    /**
     * @param array<int, array{date: string, from: CarbonImmutable, to: CarbonImmutable}> $workdays
     * @param array<string, int> $workedDates
     */
    private function daysAbsent(array $workdays, array $workedDates, ?string $joinedDate): int
    {
        return count(array_filter(
            $workdays,
            fn(array $workday) => ($joinedDate === null || $workday['date'] >= $joinedDate) && !isset($workedDates[$workday['date']]),
        ));
    }
}
