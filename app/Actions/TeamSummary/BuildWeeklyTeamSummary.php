<?php

declare(strict_types = 1);

namespace App\Actions\TeamSummary;

use App\Actions\Dashboard\MeasureTrackedTime;
use App\Actions\Reports\BuildManualTimeSummary;
use App\Actions\Reports\BuildOverviewReport;
use App\Actions\Reports\MeasureDailyTrackedTime;
use App\Actions\Reports\MeasurePtoDays;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\DTO\Reports\ManualTimeRowDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\DTO\TeamSummary\TeamSummaryRowDTO;
use App\Enums\DashboardScope;
use App\Enums\ReportTab;
use App\Enums\TeamSummaryFlag;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use Carbon\CarbonImmutable;

class BuildWeeklyTeamSummary
{
    public function __construct(
        private readonly MeasureTrackedTime $measureTrackedTime,
        private readonly MeasureDailyTrackedTime $measureDailyTrackedTime,
        private readonly MeasurePtoDays $measurePtoDays,
        private readonly ResolveWeeklyTargets $resolveWeeklyTargets,
        private readonly BuildManualTimeSummary $buildManualTimeSummary,
    ) {}

    /**
     * One row per person with all their hours in the window, whatever the project,
     * and the flags that say who needs attention.
     *
     * @param array<int, int> $userIds
     * @return array<int, TeamSummaryRowDTO> keyed by user id, flagged people first, then by name
     */
    public function handle(Organization $organization, array $userIds, DashboardWindowDTO $window): array
    {
        if ($userIds === []) {
            return [];
        }

        $people = $organization->users()
            ->whereIn('users.id', $userIds)
            ->get(['users.id', 'users.name'])
            ->sortBy(fn(User $person) => mb_strtolower($person->name))
            ->values();

        $joinedDates = [];

        foreach ($people as $person) {
            /** @var OrganizationUser $membership */
            $membership = $person->pivot;

            if ($membership->created_at !== null) {
                $joinedDates[$person->id] = $membership->created_at->setTimezone($window->timezone)->toDateString();
            }
        }

        $ids        = $people->pluck('id')->all();
        $measured   = $this->measureTrackedTime->perPerson($ids, $window, null, includeRunning: false, withPto: false);
        $daily      = $this->measureDailyTrackedTime->handle($ids, $window, null);
        $ptoSeconds = $this->measurePtoDays->handle($ids, $window);
        $targets    = $this->resolveWeeklyTargets->handle($organization, $ids, $window, $ptoSeconds, $joinedDates);
        $workdays   = array_values(array_filter(
            array_map(fn(array $day) => $day['date'], $window->daySpans()),
            fn(string $date) => !CarbonImmutable::parse($date)->isWeekend(),
        ));

        $highManualIds = $this->highManualIds($ids, $window);

        $flagged   = [];
        $unflagged = [];

        foreach ($people as $person) {
            $tracked = $measured[$person->id]['trackedSeconds'];
            $target  = $targets[$person->id];
            $joined  = $joinedDates[$person->id] ?? null;

            $missedWorkday = array_any($workdays, fn(string $date) => ($joined === null || $date >= $joined)
                && ($ptoSeconds[$person->id][$date] ?? 0) === 0
                && ($daily[$person->id][$date] ?? 0) === 0);

            $flags = array_values(array_filter([
                $missedWorkday ? TeamSummaryFlag::NoTracking : null,
                $target > 0 && $tracked * 100 < $target * BuildOverviewReport::BELOW_EXPECTED_PERCENT ? TeamSummaryFlag::BelowTarget : null,
                in_array($person->id, $highManualIds, true) ? TeamSummaryFlag::HighManualTime : null,
            ]));

            $row = new TeamSummaryRowDTO(
                userId: $person->id,
                name: $person->name,
                trackedSeconds: $tracked,
                targetSeconds: $target,
                flags: $flags,
            );

            if ($row->isFlagged()) {
                $flagged[$person->id] = $row;
            } else {
                $unflagged[$person->id] = $row;
            }
        }

        return $flagged + $unflagged;
    }

    /**
     * People over the Manual Time report's limit, read through the report itself so the
     * email flags the same people as Needs Attention.
     *
     * @param array<int, int> $userIds
     * @return list<int>
     */
    private function highManualIds(array $userIds, DashboardWindowDTO $window): array
    {
        $summary = $this->buildManualTimeSummary->handle(new ReportQueryDTO(
            window: $window,
            tab: ReportTab::ManualTime,
            scope: DashboardScope::Organization,
            peopleIds: $userIds,
            projectIds: null,
            roleSlugs: null,
            selectedPeopleIds: [],
            offeredPeopleIds: null,
            visibleProjectIds: null,
            visiblePeopleIds: null,
        ));

        return array_values(array_map(
            fn(ManualTimeRowDTO $row) => $row->userId,
            array_filter($summary->rows, fn(ManualTimeRowDTO $row) => $row->isHighManual),
        ));
    }
}
