<?php

declare(strict_types = 1);

use App\Models\Activity;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Screenshot;
use App\Models\Task;
use App\Models\TrackingSession;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

/** @return array{project: Project, task: Task, entryId: int, screenshotId: int} */
function seedUserDashboardOrganization(Organization $organization, User $user, string $name, int $seconds, int $idleSamples): array
{
    [$project, $task] = $organization->run(function () use ($name) {
        $project = Project::factory()->create(['name' => "{$name} project"]);

        return [$project, Task::factory()->create(['project_id' => $project->id, 'title' => "{$name} task"])];
    });

    $startedAt = CarbonImmutable::parse('2026-10-07 08:00:00', 'UTC');
    $entry     = userDashboardEntry($organization, $user, $startedAt, $seconds, ['project_id' => $project->id, 'task_id' => $task->id]);

    $screenshotId = $organization->run(function () use ($user, $entry, $startedAt, $idleSamples) {
        $session = TrackingSession::factory()->startedBy($user)->create();

        foreach (range(1, $idleSamples) as $minute) {
            Activity::factory()->forSession($session)->idle()->at($startedAt->addMinutes($minute))->create();
            Activity::factory()->forSession($session)->idle()->inMeeting()->at($startedAt->addMinutes(4 + $minute))->create();
        }

        return Screenshot::factory()->create(['time_entry_id' => $entry->id, 'captured_at' => $startedAt->addMinutes(5)])->id;
    });

    return ['project' => $project, 'task' => $task, 'entryId' => $entry->id, 'screenshotId' => $screenshotId];
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 15:00:00', 'UTC'));
});

test('the user dashboard of one organization shows none of the user data from another', function (): void {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'UTC']);
    $a    = $user->currentOrganization;
    $b    = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create()->currentOrganization;

    $b->users()->attach($user, ['role_id' => $b->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $own   = seedUserDashboardOrganization($a, $user, 'Alpha', 600, 1);
    $other = seedUserDashboardOrganization($b, $user, 'Bravo', 1800, 2);

    $summary = userDashboardSlot($user, 'summary', organization: $a);

    expect($summary['trackedSeconds'])->toBe(600)
        ->and($summary['idleSeconds'])->toBe(60)
        ->and($summary['meetingSeconds'])->toBe(60);

    $bands = userDashboardSlot($user, 'timeline', organization: $a)['days'][0]['bands'];

    expect(array_column($bands, 'id'))->toBe([$own['entryId']])
        ->and(array_column(userDashboardSlot($user, 'recentScreencasts', organization: $a)['data'], 'id'))->toBe([$own['screenshotId']])->not->toContain($other['screenshotId'])
        ->and(array_column(userDashboardSlot($user, 'topProjects', organization: $a)['slices'], 'label'))->toBe(['Alpha project'])
        ->and(array_column(userDashboardSlot($user, 'topTasks', organization: $a)['tasks'], 'title'))->toBe(['Alpha task']);
});

test('the export of one organization holds none of the user rows from another', function (): void {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'UTC']);
    $a    = $user->currentOrganization;
    $b    = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create()->currentOrganization;

    $b->users()->attach($user, ['role_id' => $b->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    seedUserDashboardOrganization($a, $user, 'Alpha', 600, 1);
    seedUserDashboardOrganization($b, $user, 'Bravo', 1800, 2);

    $content = actingAs($user)->get(userDashboardExportUrl($a))->assertOk()->streamedContent();

    expect($content)->toContain('Alpha project')
        ->and($content)->toContain('Alpha task')
        ->and($content)->not->toContain('Bravo');
});

test('the viewer role and projects come from the current organization only', function (): void {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();
    $a    = $user->currentOrganization;
    $b    = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create()->currentOrganization;

    $b->users()->attach($user, ['role_id' => $b->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    attachToProject($a, $a->run(fn() => Project::factory()->create(['name' => 'Alpha project'])), $user);
    attachToProject($b, $b->run(fn() => Project::factory()->create(['name' => 'Bravo project'])), $user);

    actingAs($user)
        ->get(userDashboardUrl($a))
        ->assertInertia(fn(Assert $page) => $page
            ->where('viewer.role', 'Developer')
            ->where('viewer.projects', ['Alpha project']));

    actingAs($user)
        ->get(userDashboardUrl($b))
        ->assertInertia(fn(Assert $page) => $page
            ->where('viewer.role', 'Product Manager')
            ->where('viewer.projects', ['Bravo project']));
});
