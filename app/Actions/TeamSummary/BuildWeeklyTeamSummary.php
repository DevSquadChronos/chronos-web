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
use App\Models\User;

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
     * One row per person with their hours in the window, and the flags that say who
     * needs attention. Hours and flags count only the given projects, as Reports does
     * for a manager; null counts every project.
     *
     * @param array<int, int> $userIds
     * @param ?array<int, int> $projectIds
     * @return array<int, TeamSummaryRowDTO> keyed by user id: flagged people first, worst first (most flags,
     *                                        then the biggest gap to target, then name), then everyone else by name
     */
    public function handle(Organization $organization, array $userIds, DashboardWindowDTO $window, ?array $projectIds = null): array
    {
        if ($userIds === []) {
            return [];
        }

        $people = $organization->users()
            ->whereIn('users.id', $userIds)
            ->orderBy('users.name')
            ->get(['users.id', 'users.name']);

        /** @var array<int, string> $joinedDates */
        $joinedDates = $people
            ->mapWithKeys(fn(User $person) => [$person->id => $person->pivot->created_at?->setTimezone($window->timezone)->toDateString()])
            ->filter()
            ->all();

        $ids        = $people->pluck('id')->all();
        $measured   = $this->measureTrackedTime->perPerson($ids, $window, $projectIds, includeRunning: false, withPto: false, withManual: false);
        $daily      = $this->measureDailyTrackedTime->handle($ids, $window, $projectIds);
        $ptoSeconds = $this->measurePtoDays->handle($ids, $window);
        $targets    = $this->resolveWeeklyTargets->handle($organization, $ids, $window, $ptoSeconds, $joinedDates);
        $workdays   = array_column($window->endedWorkdays(), 'date');

        $previous   = $this->measureTrackedTime->perPerson($ids, $window->previous(), $projectIds, includeRunning: false, withPto: false, withManual: false);
        $manualRows = $this->manualTimeRows($ids, $window, $projectIds);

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
                ($manualRows[$person->id] ?? null)?->isHighManual ? TeamSummaryFlag::HighManualTime : null,
            ]));

            $row = new TeamSummaryRowDTO(
                userId: $person->id,
                name: $person->name,
                trackedSeconds: $tracked,
                targetSeconds: $target,
                flags: $flags,
                manualSeconds: $manualRows[$person->id]->manualSeconds ?? 0,
                previousSeconds: $previous[$person->id]['trackedSeconds'],
                idleSeconds: (int) round($measured[$person->id]['idleSeconds']),
                meetingSeconds: (int) round($measured[$person->id]['meetingSeconds']),
            );

            if ($row->isFlagged()) {
                $flagged[$person->id] = $row;
            } else {
                $unflagged[$person->id] = $row;
            }
        }

        uasort($flagged, fn(TeamSummaryRowDTO $firstRow, TeamSummaryRowDTO $secondRow): int => [count($secondRow->flags), $secondRow->targetSeconds - $secondRow->trackedSeconds]
            <=> [count($firstRow->flags), $firstRow->targetSeconds - $firstRow->trackedSeconds]);

        return $flagged + $unflagged;
    }

    /**
     * The Manual Time report's rows for these people, read through the report itself so
     * the email flags the same people as Needs Attention.
     *
     * @param array<int, int> $userIds
     * @param ?array<int, int> $projectIds
     * @return array<int, ManualTimeRowDTO> keyed by user id, only people with manual time
     */
    private function manualTimeRows(array $userIds, DashboardWindowDTO $window, ?array $projectIds): array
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
            visibleProjectIds: $projectIds,
            visiblePeopleIds: null,
        ));

        return array_column($summary->rows, null, 'userId');
    }
}
