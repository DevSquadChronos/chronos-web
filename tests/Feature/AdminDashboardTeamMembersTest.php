<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/**
 * @return array{count: int, online: int}
 */
function teamMembersPayload(User $user): array
{
    $url = route('dashboard.admin', ['organization' => $user->currentOrganization->slug]);

    actingAs($user);

    $page = get($url)->viewData('page');

    /** @var array{count: int, online: int} $payload */
    $payload = get($url, [
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'dashboard/admin',
        'X-Inertia-Partial-Data'      => 'teamMembers',
    ])->viewData('page')['props']['teamMembers'];

    return $payload;
}

/** @return array{slots: array<int, string>} */
function teamMembersSurfaceFor(User $user): array
{
    $url = route('dashboard.admin', ['organization' => $user->currentOrganization->slug]);

    $page = actingAs($user)->get($url)->viewData('page');

    return ['slots' => array_keys($page['deferredProps'])];
}

test('the count is every active member of the organization', function (): void {
    $owner = User::factory()->withOrganization()->create();
    User::factory()->count(3)->create()->each(
        fn(User $member) => $owner->currentOrganization->users()->attach($member, ['role_id' => $owner->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)])
    );

    expect(teamMembersPayload($owner)['count'])->toBe(4);
});

test('a deactivated member is not counted', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $member = User::factory()->create();
    $owner->currentOrganization->users()->attach($member, ['role_id' => $owner->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $owner->currentOrganization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    expect(teamMembersPayload($owner)['count'])->toBe(1);
});

test('a member whose latest session ended within the last 15 minutes counts as online', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $member = User::factory()->create();
    $owner->currentOrganization->users()->attach($member, ['role_id' => $owner->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $owner->currentOrganization->run(function () use ($member): void {
        TimeEntry::factory()->forUser($member->id)->create([
            'started_at' => Carbon::now()->subMinutes(20),
            'ended_at'   => Carbon::now()->subMinutes(5),
        ]);
    });

    expect(teamMembersPayload($owner)['online'])->toBe(1);
});

test('a member whose latest session ended more than 15 minutes ago does not count as online', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $member = User::factory()->create();
    $owner->currentOrganization->users()->attach($member, ['role_id' => $owner->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $owner->currentOrganization->run(function () use ($member): void {
        TimeEntry::factory()->forUser($member->id)->create([
            'started_at' => Carbon::now()->subMinutes(40),
            'ended_at'   => Carbon::now()->subMinutes(20),
        ]);
    });

    expect(teamMembersPayload($owner)['online'])->toBe(0);
});

test('a member with several recent sessions counts once', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $member = User::factory()->create();
    $owner->currentOrganization->users()->attach($member, ['role_id' => $owner->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $owner->currentOrganization->run(function () use ($member): void {
        TimeEntry::factory()->forUser($member->id)->count(3)->create([
            'started_at' => Carbon::now()->subMinutes(10),
            'ended_at'   => Carbon::now()->subMinutes(2),
        ]);
    });

    expect(teamMembersPayload($owner)['online'])->toBe(1);
});

test('online is not affected by the selected date range', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $member = User::factory()->create();
    $owner->currentOrganization->users()->attach($member, ['role_id' => $owner->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $owner->currentOrganization->run(function () use ($member): void {
        TimeEntry::factory()->forUser($member->id)->create([
            'started_at' => Carbon::now()->subMinutes(10),
            'ended_at'   => Carbon::now()->subMinutes(2),
        ]);
    });

    $url = route('dashboard.admin', [
        'organization' => $owner->currentOrganization->slug,
        'range'        => 30,
    ]);

    actingAs($owner);
    $page = get($url)->viewData('page');

    /** @var array{count: int, online: int} $payload */
    $payload = get($url, [
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'dashboard/admin',
        'X-Inertia-Partial-Data'      => 'teamMembers',
    ])->viewData('page')['props']['teamMembers'];

    expect($payload['online'])->toBe(1);
});

test('a product manager count and online figure are scoped to their own team', function (): void {
    $manager  = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->withOrganizationPermission(OrganizationPermission::ViewAdminDashboard)->create();
    $teammate = User::factory()->create();
    $outsider = User::factory()->create();
    $manager->currentOrganization->users()->attach($teammate, ['role_id' => $manager->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $manager->currentOrganization->users()->attach($outsider, ['role_id' => $manager->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $manager->currentOrganization->run(function () use ($manager, $teammate, $outsider): void {
        $own       = Project::factory()->create();
        $unrelated = Project::factory()->create();

        DB::table('project_user')->insert([
            ['organization_id' => $own->organization_id, 'project_id' => $own->id, 'user_id' => $manager->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $own->organization_id, 'project_id' => $own->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $unrelated->organization_id, 'project_id' => $unrelated->id, 'user_id' => $outsider->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        TimeEntry::factory()->forUser($outsider->id)->forProject($unrelated)->create([
            'started_at' => Carbon::now()->subMinutes(10),
            'ended_at'   => Carbon::now()->subMinutes(2),
        ]);
    });

    $payload = teamMembersPayload($manager);

    expect($payload['count'])->toBe(2)
        ->and($payload['online'])->toBe(0);
});

test('a developer is denied the team members figure', function (): void {
    $developer = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->withOrganizationPermission(OrganizationPermission::ViewAdminDashboard)->create();

    expect(teamMembersSurfaceFor($developer)['slots'])->not->toContain('teamMembers');
});

test('the count reflects a role filter', function (): void {
    $owner = User::factory()->withOrganization()->create();

    $manager   = User::factory()->create();
    $memberOne = User::factory()->create();
    $memberTwo = User::factory()->create();
    $owner->currentOrganization->users()->attach($manager, ['role_id' => $owner->currentOrganization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);
    $owner->currentOrganization->users()->attach($memberOne, ['role_id' => $owner->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $owner->currentOrganization->users()->attach($memberTwo, ['role_id' => $owner->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $url = route('dashboard.admin', [
        'organization' => $owner->currentOrganization->slug,
        'role'         => [DefaultOrganizationRoles::MEMBER],
    ]);

    actingAs($owner);
    $page = get($url)->viewData('page');

    /** @var array{count: int, online: int} $payload */
    $payload = get($url, [
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'dashboard/admin',
        'X-Inertia-Partial-Data'      => 'teamMembers',
    ])->viewData('page')['props']['teamMembers'];

    expect($payload['count'])->toBe(2);
});

test('the count reflects a project filter', function (): void {
    $owner = User::factory()->withOrganization()->create();

    $memberOnProject    = User::factory()->create();
    $memberNotOnProject = User::factory()->create();
    $owner->currentOrganization->users()->attach($memberOnProject, ['role_id' => $owner->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $owner->currentOrganization->users()->attach($memberNotOnProject, ['role_id' => $owner->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $projectId = $owner->currentOrganization->run(function () use ($memberOnProject) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $memberOnProject->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return $project->id;
    });

    $url = route('dashboard.admin', [
        'organization' => $owner->currentOrganization->slug,
        'project'      => [$projectId],
    ]);

    actingAs($owner);
    $page = get($url)->viewData('page');

    /** @var array{count: int, online: int} $payload */
    $payload = get($url, [
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'dashboard/admin',
        'X-Inertia-Partial-Data'      => 'teamMembers',
    ])->viewData('page')['props']['teamMembers'];

    expect($payload['count'])->toBe(1);
});

test('the count reflects a role filter and a project filter combined', function (): void {
    $owner = User::factory()->withOrganization()->create();

    $matchesBoth        = User::factory()->create();
    $matchesRoleOnly    = User::factory()->create();
    $matchesProjectOnly = User::factory()->create();
    $owner->currentOrganization->users()->attach($matchesBoth, ['role_id' => $owner->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $owner->currentOrganization->users()->attach($matchesRoleOnly, ['role_id' => $owner->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $owner->currentOrganization->users()->attach($matchesProjectOnly, ['role_id' => $owner->currentOrganization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $projectId = $owner->currentOrganization->run(function () use ($matchesBoth, $matchesProjectOnly) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $matchesBoth->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $matchesProjectOnly->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        return $project->id;
    });

    $url = route('dashboard.admin', [
        'organization' => $owner->currentOrganization->slug,
        'role'         => [DefaultOrganizationRoles::MEMBER],
        'project'      => [$projectId],
    ]);

    actingAs($owner);
    $page = get($url)->viewData('page');

    /** @var array{count: int, online: int} $payload */
    $payload = get($url, [
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'dashboard/admin',
        'X-Inertia-Partial-Data'      => 'teamMembers',
    ])->viewData('page')['props']['teamMembers'];

    expect($payload['count'])->toBe(1);
});

test('the count returns to the total when filters are cleared', function (): void {
    $owner = User::factory()->withOrganization()->create();
    User::factory()->count(3)->create()->each(
        fn(User $member) => $owner->currentOrganization->users()->attach($member, ['role_id' => $owner->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)])
    );

    $filteredUrl = route('dashboard.admin', [
        'organization' => $owner->currentOrganization->slug,
        'role'         => [DefaultOrganizationRoles::MEMBER],
    ]);
    $clearedUrl = route('dashboard.admin', ['organization' => $owner->currentOrganization->slug]);

    actingAs($owner);
    $page = get($clearedUrl)->viewData('page');

    /** @var array{count: int, online: int} $filteredPayload */
    $filteredPayload = get($filteredUrl, [
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'dashboard/admin',
        'X-Inertia-Partial-Data'      => 'teamMembers',
    ])->viewData('page')['props']['teamMembers'];

    /** @var array{count: int, online: int} $clearedPayload */
    $clearedPayload = get($clearedUrl, [
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'dashboard/admin',
        'X-Inertia-Partial-Data'      => 'teamMembers',
    ])->viewData('page')['props']['teamMembers'];

    expect($filteredPayload['count'])->toBe(3)
        ->and($clearedPayload['count'])->toBe(4);
});

test('another organization members never reach the count', function (): void {
    $owner = User::factory()->withOrganization()->create();
    $other = Organization::factory()->create();

    User::factory()->count(5)->create()->each(
        fn(User $member) => $other->users()->attach($member, ['role_id' => $other->roleIdFor(DefaultOrganizationRoles::MEMBER)])
    );

    expect(teamMembersPayload($owner)['count'])->toBe(1);
});
