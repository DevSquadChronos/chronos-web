<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\Actions\Dashboard\MeasureTrackedTime;
use App\DTO\Reports\OverviewPersonDTO;
use App\DTO\Reports\OverviewReportDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\Enums\OverviewDayState;
use App\Enums\ReportFlag;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;

class BuildOverviewReport
{
    public const int WORKDAY_SECONDS = 28_800;

    public const int SHORT_DAY_SECONDS = 21_600;

    public const int BELOW_EXPECTED_PERCENT = 92;

    public const int ABOVE_EXPECTED_PERCENT = 108;

    public const int HIGH_MANUAL_PERCENT = 10;

    public const int ACTIVITY_RANGE_POINTS = 8;

    public function __construct(
        private readonly MeasureTrackedTime $measureTrackedTime,
        private readonly MeasureDailyTrackedTime $measureDailyTrackedTime,
        private readonly MeasureOverviewActivity $measureOverviewActivity,
        private readonly ResolveActivityBaseline $resolveActivityBaseline,
        private readonly MeasurePtoDays $measurePtoDays,
    ) {}

    public function handle(ReportQueryDTO $query): OverviewReportDTO
    {
        $userIds    = $query->peopleIds;
        $window     = $query->window;
        $days       = $window->daySpans();
        $workdays   = $window->endedWorkdays();
        $today      = CarbonImmutable::now($window->timezone)->toDateString();
        $projectIds = $query->projectIds ?? $query->visibleProjectIds;

        $measured      = $this->measureTrackedTime->perPerson($userIds, $window, $projectIds, withPto: false, withActivity: false);
        $withPto       = $this->measureTrackedTime->perPerson($userIds, $window, $projectIds, withActivity: false);
        $dailyTracked  = $this->measureDailyTrackedTime->handle($userIds, $window, $projectIds);
        $activity      = $this->measureOverviewActivity->handle($query);
        $dailyActivity = $activity['activity'];
        $flagActivity  = $activity['flagActivity'];

        [$flagMeasured, $flagDailyTracked] = $query->projectIds === null
            ? [$measured, $dailyTracked]
            : [
                $this->measureTrackedTime->perPerson($userIds, $window, $query->visibleProjectIds, withPto: false, withActivity: false),
                $this->measureDailyTrackedTime->handle($userIds, $window, $query->visibleProjectIds),
            ];

        $baseline = $this->resolveActivityBaseline->handle($userIds, $window, $query->visibleProjectIds);
        $ptoDays  = $this->measurePtoDays->handle($userIds, $window);

        $people = array_map(function (User $person) use ($measured, $withPto, $activity, $dailyTracked, $dailyActivity, $flagMeasured, $flagActivity, $flagDailyTracked, $baseline, $ptoDays, $days, $workdays, $today): OverviewPersonDTO {
            $ptoSeconds         = $ptoDays[$person->id] ?? [];
            $expectedSeconds    = $this->expectedSeconds($workdays, $ptoSeconds);
            $pastTrackedSeconds = array_sum(array_filter($flagDailyTracked[$person->id] ?? [], fn(string $date) => $date < $today, ARRAY_FILTER_USE_KEY));

            return new OverviewPersonDTO(
                userId: $person->id,
                name: $person->name,
                avatar: $person->avatar,
                role: $person->getAttribute('role_name'),
                trackedSeconds: $withPto[$person->id]['trackedSeconds'],
                workedSeconds: $measured[$person->id]['trackedSeconds'],
                idleSeconds: $this->withinTracked($activity['idle'][$person->id] ?? [], $measured[$person->id]['trackedSeconds']),
                meetingSeconds: $this->withinTracked($activity['meeting'][$person->id] ?? [], $measured[$person->id]['trackedSeconds']),
                manualSeconds: $measured[$person->id]['manualSeconds'],
                activityPercent: $this->weightedActivity(
                    [$person->id => $dailyTracked[$person->id] ?? []],
                    [$person->id => $dailyActivity[$person->id] ?? []],
                ),
                expectedSeconds: $expectedSeconds,
                flags: $this->flags($flagMeasured[$person->id], $flagActivity[$person->id] ?? [], $baseline[$person->id] ?? null, $expectedSeconds, $pastTrackedSeconds),
                days: array_map(fn(array $day) => $this->day(
                    $dailyTracked[$person->id][$day['date']] ?? 0,
                    $day['isWeekend'],
                    $ptoSeconds[$day['date']] ?? 0,
                    $day['date'] === $today,
                ), $days),
            );
        }, $this->people($userIds));

        return new OverviewReportDTO(
            days: array_map(fn(array $day) => ['date' => $day['date'], 'isWeekend' => $day['isWeekend']], $days),
            people: $people,
            activityPercent: $this->weightedActivity($dailyTracked, $dailyActivity),
        );
    }

    /**
     * @param array<int, int> $userIds
     * @return list<User>
     */
    private function people(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        /** @var Organization $organization */
        $organization = tenant();

        return array_values($organization->users()
            ->whereIn('users.id', $userIds)
            ->leftJoin('roles', 'roles.id', '=', 'organization_user.role_id')
            ->orderBy('users.name')
            ->get(['users.id', 'users.name', 'users.avatar', 'roles.name as role_name'])
            ->all());
    }

    /**
     * @param array<int, array<string, int>> $dailyTracked
     * @param array<int, array<string, float>> $dailyActivity
     */
    private function weightedActivity(array $dailyTracked, array $dailyActivity): ?int
    {
        $weighted = 0.0;
        $tracked  = 0;

        foreach ($dailyActivity as $userId => $activityByDay) {
            foreach ($activityByDay as $date => $activity) {
                $seconds = $dailyTracked[$userId][$date] ?? 0;
                $weighted += $activity * $seconds;
                $tracked += $seconds;
            }
        }

        return $tracked > 0 ? (int) round($weighted / $tracked) : null;
    }

    /**
     * @param array{trackedSeconds: int, manualSeconds: int, idleSeconds: int, meetingSeconds: int} $measured
     * @param array<string, float> $activityByDay
     * @return list<ReportFlag>
     */
    private function flags(array $measured, array $activityByDay, ?int $usualActivity, int $expectedSeconds, int $pastTrackedSeconds): array
    {
        $tracked = $measured['trackedSeconds'];

        return array_values(array_filter(ReportFlag::cases(), fn(ReportFlag $flag) => match ($flag) {
            ReportFlag::BelowExpected => $expectedSeconds > 0 && $pastTrackedSeconds * 100 < $expectedSeconds * self::BELOW_EXPECTED_PERCENT,
            ReportFlag::AboveExpected => $expectedSeconds > 0 && $pastTrackedSeconds * 100 > $expectedSeconds * self::ABOVE_EXPECTED_PERCENT,
            ReportFlag::LowActivity   => $usualActivity !== null && array_any($activityByDay, fn(float $activity) => round($activity) < $usualActivity - self::ACTIVITY_RANGE_POINTS),
            ReportFlag::HighManual    => $measured['manualSeconds'] * 100 > $tracked * self::HIGH_MANUAL_PERCENT,
        }));
    }

    /**
     * The period total of daily seconds, rounded and kept between zero and the person's tracked time.
     *
     * @param array<string, float> $secondsByDay
     */
    private function withinTracked(array $secondsByDay, int $trackedSeconds): int
    {
        return max(0, min((int) round(array_sum($secondsByDay)), $trackedSeconds));
    }

    /**
     * @param array<int, array{date: string, from: CarbonImmutable, to: CarbonImmutable}> $workdays
     * @param array<string, int> $ptoSeconds
     */
    private function expectedSeconds(array $workdays, array $ptoSeconds): int
    {
        return array_sum(array_map(fn(array $day) => self::WORKDAY_SECONDS - min(self::WORKDAY_SECONDS, $ptoSeconds[$day['date']] ?? 0), $workdays));
    }

    /** @return array{seconds: int, ptoSeconds: int, state: OverviewDayState} */
    private function day(int $seconds, bool $isWeekend, int $ptoSeconds, bool $isToday): array
    {
        return [
            'seconds'    => $seconds,
            'ptoSeconds' => $ptoSeconds,
            'state'      => match (true) {
                $ptoSeconds > 0                                => OverviewDayState::Pto,
                $seconds === 0 && $isWeekend                   => OverviewDayState::WeekendOff,
                $isToday && $seconds < self::SHORT_DAY_SECONDS => OverviewDayState::InProgress,
                $seconds === 0                                 => OverviewDayState::Missing,
                $seconds < self::SHORT_DAY_SECONDS             => OverviewDayState::Short,
                $seconds <= self::WORKDAY_SECONDS              => OverviewDayState::Expected,
                default                                        => OverviewDayState::Over,
            },
        ];
    }
}
