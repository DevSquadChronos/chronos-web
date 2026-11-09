<?php

declare(strict_types = 1);

use App\Actions\Reports\MeasureDailyTrackedTime;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\DashboardPeriod;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;

/**
 * @param array<int, int> $userIds
 * @param ?array<int, int> $projectIds
 * @return array<int, array<string, int>>
 */
function measureDailyTracked(Organization $organization, array $userIds, ?array $projectIds = null, string $timezone = 'UTC'): array
{
    $window = DashboardWindowDTO::forDates(DashboardPeriod::Range, '2026-10-19', '2026-10-25', $timezone);

    return $organization->run(fn() => app(MeasureDailyTrackedTime::class)->handle($userIds, $window, $projectIds));
}

test('tracked seconds are summed per person and per day', function (): void {
    ['organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    $bob   = reportsMember($organization, 'Bob Dev');

    userDashboardEntry($organization, $alice, CarbonImmutable::parse('2026-10-20 09:00:00'), 7200, ['project_id' => $project->id]);
    userDashboardEntry($organization, $alice, CarbonImmutable::parse('2026-10-20 14:00:00'), 3600, ['project_id' => $project->id]);
    userDashboardEntry($organization, $alice, CarbonImmutable::parse('2026-10-21 09:00:00'), 1800, ['project_id' => $project->id]);
    userDashboardEntry($organization, $bob, CarbonImmutable::parse('2026-10-21 09:00:00'), 3600, ['project_id' => $project->id]);
    userDashboardEntry($organization, $bob, CarbonImmutable::parse('2026-10-26 09:00:00'), 3600, ['project_id' => $project->id]);

    expect(measureDailyTracked($organization, [$alice->id, $bob->id]))->toBe([
        $alice->id => ['2026-10-20' => 10800, '2026-10-21' => 1800],
        $bob->id   => ['2026-10-21' => 3600],
    ]);
});

test('an entry starting late in the evening counts on its start day in the report timezone', function (): void {
    ['organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');

    userDashboardEntry($organization, $alice, CarbonImmutable::parse('2026-10-20 23:30:00', 'America/New_York'), 7200, ['project_id' => $project->id]);

    expect(measureDailyTracked($organization, [$alice->id], timezone: 'America/New_York'))->toBe([$alice->id => ['2026-10-20' => 7200]])
        ->and(measureDailyTracked($organization, [$alice->id]))->toBe([$alice->id => ['2026-10-21' => 7200]]);
});

test('the project filter, soft deletes and other organizations are honoured', function (): void {
    ['organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    $other = $organization->run(fn() => Project::factory()->create());

    userDashboardEntry($organization, $alice, CarbonImmutable::parse('2026-10-20 09:00:00'), 3600, ['project_id' => $project->id]);
    userDashboardEntry($organization, $alice, CarbonImmutable::parse('2026-10-20 11:00:00'), 1200, ['project_id' => $other->id]);
    userDashboardEntry($organization, $alice, CarbonImmutable::parse('2026-10-20 13:00:00'), 600, ['project_id' => $project->id])->delete();

    $organizationB = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create()->currentOrganization;
    $organizationB->users()->attach($alice, ['role_id' => $organizationB->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $projectB = $organizationB->run(fn() => Project::factory()->create());
    userDashboardEntry($organizationB, $alice, CarbonImmutable::parse('2026-10-20 15:00:00'), 900, ['project_id' => $projectB->id]);

    expect(measureDailyTracked($organization, [$alice->id]))->toBe([$alice->id => ['2026-10-20' => 4800]])
        ->and(measureDailyTracked($organization, [$alice->id], [$project->id]))->toBe([$alice->id => ['2026-10-20' => 3600]]);
});
