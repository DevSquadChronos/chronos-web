<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Actions\Reports\BuildManualTimeSummary;
use App\Actions\Reports\ResolveReportQuery;
use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\DTO\Reports\ManualTimeRowDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\Enums\DashboardScope;
use App\Enums\ReportTab;
use App\Models\User;

/**
 * People whose manual time share is above the Manual Time report's limit, read through the report's own summary so both
 * views always flag the same people with the same numbers. A Product Manager's rows use the dashboard scope, which can
 * reach past the viewer's own projects (reporting line).
 */
class ListHighManualTime
{
    private const int LIMIT = 5;

    public function __construct(
        private readonly ResolveReportQuery $resolveReportQuery,
        private readonly BuildManualTimeSummary $buildManualTimeSummary,
    ) {}

    /**
     * @return array{highManualTime: array{total: int, people: list<array{userId: int, name: string, avatar: ?string, manualSeconds: int, trackedSeconds: int, share: float}>}}
     */
    public function handle(CompanyDashboardQueryDTO $query): array
    {
        $reportQuery = $query->scopeUserIds === null
            ? $this->resolveReportQuery->handle(
                organization: $query->organization,
                viewer: $query->viewer,
                window: $query->window,
                tab: ReportTab::ManualTime,
                requestedTeamSlugs: $query->roleSlug === null ? [] : [$query->roleSlug],
                requestedPersonIds: [],
                requestedProjectIds: [],
            )
            : new ReportQueryDTO(
                window: $query->window,
                tab: ReportTab::ManualTime,
                scope: DashboardScope::Projects,
                peopleIds: $query->userIds,
                projectIds: $query->projectIds,
                roleSlugs: $query->roleSlug === null ? null : [$query->roleSlug],
                selectedPeopleIds: [],
                offeredPeopleIds: $query->userIds,
                visibleProjectIds: $query->projectIds,
                visiblePeopleIds: $query->scopeUserIds,
            );

        $flagged = array_values(array_filter(
            $this->buildManualTimeSummary->handle($reportQuery)->rows,
            fn(ManualTimeRowDTO $row) => $row->isHighManual,
        ));
        $shown   = array_slice($flagged, 0, self::LIMIT);
        $avatars = User::query()->whereKey(array_map(fn(ManualTimeRowDTO $row) => $row->userId, $shown))->get()->keyBy('id');

        return [
            'highManualTime' => [
                'total'  => count($flagged),
                'people' => array_map(fn(ManualTimeRowDTO $row) => [
                    'userId'         => $row->userId,
                    'name'           => $row->name,
                    'avatar'         => $avatars->get($row->userId)?->avatar,
                    'manualSeconds'  => $row->manualSeconds,
                    'trackedSeconds' => $row->trackedSeconds,
                    'share'          => $row->share,
                ], $shown),
            ],
        ];
    }
}
