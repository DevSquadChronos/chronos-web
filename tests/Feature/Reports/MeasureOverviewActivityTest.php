<?php

declare(strict_types = 1);

use App\Actions\Reports\MeasureOverviewActivity;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\Enums\DashboardPeriod;
use App\Enums\DashboardScope;
use App\Enums\ReportTab;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

/**
 * @param array<int, int> $userIds
 * @param ?array<int, int> $projectIds
 * @return array{activity: array<int, array<string, float>>, flagActivity: array<int, array<string, float>>, idle: array<int, array<string, float>>}
 */
function measureOverviewActivity(Organization $organization, array $userIds, ?array $projectIds = null, string $timezone = 'UTC'): array
{
    $query = new ReportQueryDTO(
        window: DashboardWindowDTO::forDates(DashboardPeriod::Range, '2026-10-19', '2026-10-25', $timezone),
        tab: ReportTab::Overview,
        scope: DashboardScope::Organization,
        peopleIds: $userIds,
        projectIds: $projectIds,
        roleSlugs: null,
        selectedPeopleIds: [],
        offeredPeopleIds: null,
        visibleProjectIds: null,
        visiblePeopleIds: null,
    );

    return $organization->run(fn() => app(MeasureOverviewActivity::class)->handle($query));
}

test('a day averages the higher of mouse and keyboard over its samples', function (): void {
    ['organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice   = reportsMember($organization, 'Alice Dev');
    $session = reportsSession($organization, $alice, $project);

    reportsSamples($organization, $session, '2026-10-20 09:00:00', mouse: 40, keyboard: 70);
    reportsSamples($organization, $session, '2026-10-20 10:00:00', mouse: 90, keyboard: 10);
    reportsSamples($organization, $session, '2026-10-22 10:00:00', mouse: 40, keyboard: 70);
    reportsSamples($organization, $session, '2026-10-27 10:00:00', mouse: 10, keyboard: 10);

    expect(measureOverviewActivity($organization, [$alice->id])['activity'])->toBe([
        $alice->id => ['2026-10-20' => 80.0, '2026-10-22' => 70.0],
    ]);
});

test('samples are bucketed by capture time in the report timezone', function (): void {
    ['organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice   = reportsMember($organization, 'Alice Dev');
    $session = reportsSession($organization, $alice, $project);

    reportsSamples($organization, $session, '2026-10-21 02:00:00', mouse: 60);

    expect(measureOverviewActivity($organization, [$alice->id], timezone: 'America/New_York')['activity'])->toBe([$alice->id => ['2026-10-20' => 60.0]])
        ->and(measureOverviewActivity($organization, [$alice->id])['activity'])->toBe([$alice->id => ['2026-10-21' => 60.0]]);
});

test('the project filter applies through the session task, keeps every project for the flags and excludes other organizations', function (): void {
    ['organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    $other = $organization->run(fn() => Project::factory()->create());

    reportsSamples($organization, reportsSession($organization, $alice, $project), '2026-10-20 09:00:00', mouse: 80);
    reportsSamples($organization, reportsSession($organization, $alice, $other), '2026-10-20 10:00:00', mouse: 20);

    $organizationB = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create()->currentOrganization;
    $organizationB->users()->attach($alice, ['role_id' => $organizationB->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $projectB = $organizationB->run(fn() => Project::factory()->create());
    reportsSamples($organizationB, reportsSession($organizationB, $alice, $projectB), '2026-10-20 11:00:00', mouse: 0, keyboard: 0);

    $filtered = measureOverviewActivity($organization, [$alice->id], [$project->id]);

    expect(measureOverviewActivity($organization, [$alice->id])['activity'])->toBe([$alice->id => ['2026-10-20' => 50.0]])
        ->and($filtered['activity'])->toBe([$alice->id => ['2026-10-20' => 80.0]])
        ->and($filtered['flagActivity'])->toBe([$alice->id => ['2026-10-20' => 50.0]]);
});
