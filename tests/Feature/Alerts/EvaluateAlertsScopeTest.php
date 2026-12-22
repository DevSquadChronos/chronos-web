<?php

declare(strict_types = 1);

use App\Events\AlertNotification;
use App\Models\Alert;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Event;

/**
 * A member on Apollo and a manager on Zeus, each with two hours on a task of their project.
 *
 * @return array{organization: Organization, member: User, manager: User, apollo: Project, zeus: Project}
 */
function alertScopeFixture(): array
{
    $organization = User::factory()->withOrganization()->create()->currentOrganization;
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);

    [$apollo, $zeus] = $organization->run(fn(): array => [Project::factory()->create(), Project::factory()->create()]);

    foreach ([[$apollo, $member], [$zeus, $manager]] as [$project, $user]) {
        attachToProject($organization, $project, $user);

        $organization->run(fn() => TimeEntry::factory()->create([
            'project_id'       => $project->id,
            'task_id'          => Task::factory()->create(['project_id' => $project->id])->id,
            'user_id'          => $user->id,
            'tracked_seconds'  => 7200,
            'captured_seconds' => 7200,
        ]));
    }

    return ['organization' => $organization, 'member' => $member, 'manager' => $manager, 'apollo' => $apollo, 'zeus' => $zeus];
}

/** @return list<int> */
function alertedUserIds(Organization $organization): array
{
    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    return Event::dispatched(AlertNotification::class)
        ->map(fn(array $arguments): int => $arguments[0]->recipientId)
        ->sort()
        ->values()
        ->all();
}

test('an alert for everyone reaches the members of every active project', function (): void {
    ['organization' => $organization, 'member' => $member, 'manager' => $manager] = alertScopeFixture();
    $organization->run(fn() => Alert::factory()->hourly(2)->create());

    expect(alertedUserIds($organization))->toBe([$member->id, $manager->id]);
});

test('an alert for a team reaches only the people with that role', function (): void {
    ['organization' => $organization, 'manager' => $manager] = alertScopeFixture();
    $role                                                    = $organization->roles()->where('slug', DefaultOrganizationRoles::MANAGER)->sole();
    $organization->run(fn() => Alert::factory()->hourly(2)->forTeams($role)->create());

    expect(alertedUserIds($organization))->toBe([$manager->id]);
});

test('an alert for chosen people reaches only them', function (): void {
    ['organization' => $organization, 'member' => $member] = alertScopeFixture();
    $organization->run(fn() => Alert::factory()->hourly(2)->forPeople($member)->create());

    expect(alertedUserIds($organization))->toBe([$member->id]);
});

test('an alert for one project ignores time on the others', function (): void {
    ['organization' => $organization, 'manager' => $manager, 'zeus' => $zeus] = alertScopeFixture();
    $organization->run(fn() => Alert::factory()->hourly(2)->forProjects($zeus)->create());

    expect(alertedUserIds($organization))->toBe([$manager->id]);
});

test('an alert whose only project was archived reaches nobody', function (): void {
    ['organization' => $organization, 'zeus' => $zeus] = alertScopeFixture();
    $organization->run(function () use ($zeus): void {
        Alert::factory()->hourly(2)->forProjects($zeus)->create();
        $zeus->forceFill(['archived_at' => now()])->save();
    });

    expect(alertedUserIds($organization))->toBeEmpty();
});
