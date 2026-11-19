<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-05 12:00:00', 'UTC'));
});

test('lists the top six projects by hours with share, change, people and the team doing most of the work', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $developer    = activeMemberOf($organization);
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $day          = CarbonImmutable::parse('2026-11-03 09:00', 'UTC');

    $projects = $organization->run(fn() => collect(range(1, 7))
        ->map(fn(int $rank) => Project::factory()->create(['name' => "Project {$rank}"])));

    foreach ($projects as $index => $project) {
        userDashboardEntry($organization, $developer, $day, (7 - $index) * 3600, ['project_id' => $project->id]);
    }

    userDashboardEntry($organization, $manager, $day, 9 * 3600, ['project_id' => $projects[6]->id]);
    userDashboardEntry($organization, $developer, CarbonImmutable::parse('2026-10-02 09:00', 'UTC'), 3600, ['project_id' => $projects[0]->id]);

    $payload = companyDashboardSlot($owner, 'timeByProject');
    $first   = $payload['rows'][0];
    $top     = collect($payload['rows'])->firstWhere('name', 'Project 7');

    expect($payload['totalProjects'])->toBe(7)
        ->and($payload['rows'])->toHaveCount(6)
        ->and(collect($payload['rows'])->pluck('name')->all())->not->toContain('Project 6')
        ->and($top['trackedSeconds'])->toBe(10 * 3600)
        ->and($top['people'])->toBe(2)
        ->and($top['team'])->toBe('Product Manager')
        ->and($top['change'])->toBeNull()
        ->and($first['name'])->toBe('Project 7')
        ->and(collect($payload['rows'])->firstWhere('name', 'Project 1')['change'])->toBe(['value' => 600, 'direction' => 'up'])
        ->and(collect($payload['rows'])->firstWhere('name', 'Project 1')['sharePercent'])->toBe(18.9);
});

test('the team filter only counts that role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $developer    = activeMemberOf($organization);
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $day          = CarbonImmutable::parse('2026-11-03 09:00', 'UTC');

    userDashboardEntry($organization, $developer, $day, 3600);
    userDashboardEntry($organization, $manager, $day, 3600);

    $payload = companyDashboardSlot($owner, 'timeByProject', ['role' => DefaultOrganizationRoles::MEMBER]);

    expect($payload['totalProjects'])->toBe(1)
        ->and($payload['rows'][0]['people'])->toBe(1);
});

test('lists every project for the selected period and team when asked for all of them', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $developer    = activeMemberOf($organization);
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $day          = CarbonImmutable::parse('2026-11-03 09:00', 'UTC');

    $projects = $organization->run(fn() => collect(range(1, 8))
        ->map(fn(int $rank) => Project::factory()->create(['name' => "Project {$rank}"])));

    foreach ($projects->take(7) as $index => $project) {
        userDashboardEntry($organization, $developer, $day, (7 - $index) * 3600, ['project_id' => $project->id]);
    }

    userDashboardEntry($organization, $manager, $day, 3600, ['project_id' => $projects[7]->id]);
    userDashboardEntry($organization, $developer, CarbonImmutable::parse('2026-10-20 09:00', 'UTC'), 3600, ['project_id' => $projects[7]->id]);

    $payload = companyDashboardSlot($owner, 'timeByProjectAll', ['role' => DefaultOrganizationRoles::MEMBER, 'period' => 'week']);

    expect($payload['totalProjects'])->toBe(7)
        ->and(collect($payload['rows'])->pluck('name')->all())->toBe(['Project 1', 'Project 2', 'Project 3', 'Project 4', 'Project 5', 'Project 6', 'Project 7']);
});
