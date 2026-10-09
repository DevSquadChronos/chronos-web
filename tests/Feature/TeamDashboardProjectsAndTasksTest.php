<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;

function teamProjectsOwner(): User
{
    return User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create(['timezone' => 'UTC']);
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 15:00:00', 'UTC'));
});

test('top projects ranks the selected people time, keeps five and rolls the rest into other', function () {
    $owner        = teamProjectsOwner();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    $seconds  = ['Alpha' => 7000, 'Bravo' => 6000, 'Charlie' => 5000, 'Delta' => 4000, 'Echo' => 3000, 'Foxtrot' => 2000, 'Golf' => 1000];
    $projects = $organization->run(fn() => collect($seconds)->map(fn(int $_, string $name) => Project::factory()->create(['name' => $name])));

    foreach ($seconds as $name => $duration) {
        userDashboardEntry($organization, $owner, CarbonImmutable::parse('2026-10-07 08:00'), intdiv($duration, 2), ['project_id' => $projects[$name]->id]);
        userDashboardEntry($organization, $member, CarbonImmutable::parse('2026-10-07 09:00'), intdiv($duration, 2), ['project_id' => $projects[$name]->id]);
    }

    expect(teamDashboardSlot($owner, 'topProjects'))->toBe([
        'totalSeconds' => 28000,
        'slices'       => [
            ['key' => (string) $projects['Alpha']->id, 'label' => 'Alpha', 'seconds' => 7000, 'percentage' => 25],
            ['key' => (string) $projects['Bravo']->id, 'label' => 'Bravo', 'seconds' => 6000, 'percentage' => 21],
            ['key' => (string) $projects['Charlie']->id, 'label' => 'Charlie', 'seconds' => 5000, 'percentage' => 18],
            ['key' => (string) $projects['Delta']->id, 'label' => 'Delta', 'seconds' => 4000, 'percentage' => 14],
            ['key' => (string) $projects['Echo']->id, 'label' => 'Echo', 'seconds' => 3000, 'percentage' => 11],
            ['key' => 'other', 'label' => 'Other', 'seconds' => 3000, 'percentage' => 11],
        ],
    ]);
});

test('top tasks lists the five longest tasks and time without a task has no title', function () {
    $owner        = teamProjectsOwner();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    $project = $organization->run(fn() => Project::factory()->create(['name' => 'Chronos']));
    $tasks   = $organization->run(fn() => collect(range(1, 5))->map(fn(int $n) => Task::factory()->create(['project_id' => $project->id, 'title' => "Task {$n}"])));

    foreach ($tasks as $index => $task) {
        userDashboardEntry($organization, $member, CarbonImmutable::parse('2026-10-07 08:00')->addMinutes($index * 10), 100 * ($index + 1), [
            'project_id' => $project->id,
            'task_id'    => $task->id,
        ]);
    }

    userDashboardEntry($organization, $owner, CarbonImmutable::parse('2026-10-07 11:00'), 900, ['project_id' => $project->id]);

    $rows = teamDashboardSlot($owner, 'topTasks')['tasks'];

    expect($rows)->toHaveCount(5)
        ->and(array_column($rows, 'title'))->toBe([null, 'Task 5', 'Task 4', 'Task 3', 'Task 2'])
        ->and($rows[0])->toBe([
            'key'         => "{$project->id}:none",
            'title'       => null,
            'projectId'   => $project->id,
            'projectName' => 'Chronos',
            'seconds'     => 900,
        ]);
});

test('only the selected people count', function () {
    $owner        = teamProjectsOwner();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    $project = $organization->run(fn() => Project::factory()->create(['name' => 'Chronos']));

    userDashboardEntry($organization, $owner, CarbonImmutable::parse('2026-10-07 08:00'), 600, ['project_id' => $project->id]);
    userDashboardEntry($organization, $member, CarbonImmutable::parse('2026-10-07 09:00'), 300, ['project_id' => $project->id]);

    expect(teamDashboardSlot($owner, 'topProjects', ['people' => [$member->id]])['totalSeconds'])->toBe(300)
        ->and(teamDashboardSlot($owner, 'topTasks', ['people' => [$member->id]])['tasks'][0]['seconds'])->toBe(300);
});

test('the project filter and the manager restriction narrow the ranking', function () {
    $owner        = teamProjectsOwner();
    $organization = $owner->currentOrganization;
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $member       = activeMemberOf($organization);
    $manager->update(['current_organization_id' => $organization->id]);

    [$own, $other] = $organization->run(fn() => [
        Project::factory()->create(['name' => 'Own']),
        Project::factory()->create(['name' => 'Other']),
    ]);

    attachToProject($organization, $own, $manager);
    attachToProject($organization, $own, $member);
    attachToProject($organization, $other, $member);

    userDashboardEntry($organization, $member, CarbonImmutable::parse('2026-10-07 08:00'), 600, ['project_id' => $own->id]);
    userDashboardEntry($organization, $member, CarbonImmutable::parse('2026-10-07 09:00'), 1200, ['project_id' => $other->id]);

    expect(array_column(teamDashboardSlot($manager, 'topProjects')['slices'], 'label'))->toBe(['Own'])
        ->and(array_column(teamDashboardSlot($manager, 'topTasks')['tasks'], 'projectName'))->toBe(['Own'])
        ->and(array_column(teamDashboardSlot($owner, 'topProjects', ['project' => [$other->id]])['slices'], 'label'))->toBe(['Other'])
        ->and(array_column(teamDashboardSlot($owner, 'topProjects')['slices'], 'label'))->toBe(['Other', 'Own']);
});

test('the payloads are empty for a window with no time', function () {
    $owner = teamProjectsOwner();

    expect(teamDashboardSlot($owner, 'topProjects'))->toBe(['totalSeconds' => 0, 'slices' => []])
        ->and(teamDashboardSlot($owner, 'topTasks'))->toBe(['tasks' => []]);
});
