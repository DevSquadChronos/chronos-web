<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;

function projectsTasksUser(): User
{
    return User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'UTC']);
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 15:00:00', 'UTC'));
});

test('top projects returns the five longest projects and rolls the rest into other', function (): void {
    $user         = projectsTasksUser();
    $organization = $user->currentOrganization;

    $seconds = ['Alpha' => 7000, 'Bravo' => 6000, 'Charlie' => 5000, 'Delta' => 4000, 'Echo' => 3000, 'Foxtrot' => 2000, 'Golf' => 1000];

    $projects = $organization->run(fn() => collect($seconds)->map(fn(int $_, string $name) => Project::factory()->create(['name' => $name])));

    foreach ($seconds as $name => $duration) {
        userDashboardEntry($organization, $user, CarbonImmutable::parse('2026-10-07 08:00'), $duration, ['project_id' => $projects[$name]->id]);
    }

    expect(userDashboardSlot($user, 'topProjects'))->toBe([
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

test('top projects has no other bucket when five or fewer projects have time', function (): void {
    $user         = projectsTasksUser();
    $organization = $user->currentOrganization;
    $project      = $organization->run(fn() => Project::factory()->create(['name' => 'Solo']));

    userDashboardEntry($organization, $user, CarbonImmutable::parse('2026-10-07 08:00'), 600, ['project_id' => $project->id]);

    expect(userDashboardSlot($user, 'topProjects')['slices'])->toBe([
        ['key' => (string) $project->id, 'label' => 'Solo', 'seconds' => 600, 'percentage' => 100],
    ]);
});

test('an archived project keeps its name and a project without seconds is left out', function (): void {
    $user         = projectsTasksUser();
    $organization = $user->currentOrganization;

    [$archived, $idle] = $organization->run(fn() => [
        Project::factory()->archived()->create(['name' => 'Legacy']),
        Project::factory()->create(['name' => 'Nothing yet']),
    ]);

    userDashboardEntry($organization, $user, CarbonImmutable::parse('2026-10-07 08:00'), 600, ['project_id' => $archived->id]);
    userDashboardEntry($organization, $user, CarbonImmutable::parse('2026-10-07 09:00'), 600, ['project_id' => $idle->id, 'tracked_seconds' => 0]);

    expect(userDashboardSlot($user, 'topProjects')['slices'])->toBe([
        ['key' => (string) $archived->id, 'label' => 'Legacy', 'seconds' => 600, 'percentage' => 100],
    ]);
});

test('top projects is empty for a window with no time', function (): void {
    expect(userDashboardSlot(projectsTasksUser(), 'topProjects'))->toBe(['totalSeconds' => 0, 'slices' => []]);
});

test('top tasks lists at most five tasks by tracked time with their project', function (): void {
    $user         = projectsTasksUser();
    $organization = $user->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create(['name' => 'Chronos']));
    $tasks   = $organization->run(fn() => collect(range(1, 6))->map(fn(int $n) => Task::factory()->create(['project_id' => $project->id, 'title' => "Task {$n}"])));

    foreach ($tasks as $index => $task) {
        userDashboardEntry($organization, $user, CarbonImmutable::parse('2026-10-07 08:00')->addMinutes($index * 10), 100 * ($index + 1), [
            'project_id' => $project->id,
            'task_id'    => $task->id,
        ]);
    }

    $rows = userDashboardSlot($user, 'topTasks')['tasks'];

    expect($rows)->toHaveCount(5)
        ->and(array_column($rows, 'title'))->toBe(['Task 6', 'Task 5', 'Task 4', 'Task 3', 'Task 2'])
        ->and($rows[0])->toBe([
            'key'         => "{$project->id}:{$tasks[5]->id}",
            'title'       => 'Task 6',
            'projectId'   => $project->id,
            'projectName' => 'Chronos',
            'seconds'     => 600,
        ]);
});

test('the same task title on two projects gives two rows', function (): void {
    $user         = projectsTasksUser();
    $organization = $user->currentOrganization;

    [$first, $second] = $organization->run(fn() => [
        Task::factory()->create(['title' => 'Code review']),
        Task::factory()->create(['title' => 'Code review']),
    ]);

    userDashboardEntry($organization, $user, CarbonImmutable::parse('2026-10-07 08:00'), 600, ['project_id' => $first->project_id, 'task_id' => $first->id]);
    userDashboardEntry($organization, $user, CarbonImmutable::parse('2026-10-07 09:00'), 300, ['project_id' => $second->project_id, 'task_id' => $second->id]);

    $rows = userDashboardSlot($user, 'topTasks')['tasks'];

    expect($rows)->toHaveCount(2)
        ->and(array_column($rows, 'projectId'))->toBe([$first->project_id, $second->project_id])
        ->and(array_column($rows, 'title'))->toBe(['Code review', 'Code review']);
});

test('time without a task, including a deleted task, has no title', function (): void {
    $user         = projectsTasksUser();
    $organization = $user->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create(['name' => 'Chronos']));
    $task    = $organization->run(fn() => Task::factory()->create(['project_id' => $project->id]));

    userDashboardEntry($organization, $user, CarbonImmutable::parse('2026-10-07 08:00'), 600, ['project_id' => $project->id]);
    userDashboardEntry($organization, $user, CarbonImmutable::parse('2026-10-07 09:00'), 300, ['project_id' => $project->id, 'task_id' => $task->id]);

    $organization->run(fn() => $task->delete());

    expect(userDashboardSlot($user, 'topTasks')['tasks'])->toBe([
        [
            'key'         => "{$project->id}:none",
            'title'       => null,
            'projectId'   => $project->id,
            'projectName' => 'Chronos',
            'seconds'     => 900,
        ],
    ]);
});

test('top tasks is empty for a window with no time', function (): void {
    expect(userDashboardSlot(projectsTasksUser(), 'topTasks'))->toBe(['tasks' => []]);
});
