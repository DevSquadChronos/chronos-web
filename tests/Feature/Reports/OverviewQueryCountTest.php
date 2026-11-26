<?php

declare(strict_types = 1);

use App\Actions\Reports\BuildOverviewReport;
use App\Actions\Reports\ResolveReportQuery;
use App\Actions\Reports\ResolveReportWindow;
use App\Enums\ReportPeriod;
use App\Enums\ReportTab;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;

/**
 * @param array<int, int> $projectIds
 * @return array<int, string>
 */
function overviewQueries(User $owner, Organization $organization, array $projectIds = []): array
{
    return capturedQueries(fn() => $organization->run(function () use ($owner, $organization, $projectIds): void {
        $window = app(ResolveReportWindow::class)->handle(ReportPeriod::LastWeek, $owner->resolvedTimezone());
        $query  = app(ResolveReportQuery::class)->handle($organization, $owner, $window, ReportTab::Overview, [], [], $projectIds);

        app(BuildOverviewReport::class)->handle($query);
    }));
}

function seedOverviewPeople(Organization $organization, Project $project): void
{
    foreach (['Ana', 'Bruno', 'Caio'] as $name) {
        $person  = reportsMember($organization, $name);
        $session = reportsSession($organization, $person, $project);

        reportsTrack($organization, $person, $project, '2026-10-20 10:00:00', 3600);
        reportsSamples($organization, $session, '2026-10-20 10:00:00', mouse: 50, count: 3);
        reportsSamples($organization, $session, '2026-10-01 10:00:00', mouse: 70);
    }
}

test('the overview reads activities once for the period and once for the usual level', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();
    seedOverviewPeople($organization, $project);

    expect(queriesTouching(overviewQueries($owner, $organization), 'from `activities`'))->toBe(2);
});

test('a project filter does not read activities again for the flags', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();
    seedOverviewPeople($organization, $project);

    expect(queriesTouching(overviewQueries($owner, $organization, [$project->id]), 'from `activities`'))->toBe(2);
});
