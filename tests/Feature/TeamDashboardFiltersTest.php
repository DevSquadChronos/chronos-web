<?php

declare(strict_types = 1);

use App\Actions\Dashboard\TeamDashboardWidgets;
use App\DTO\Dashboard\TeamDashboardQueryDTO;
use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\partialMock;

/** @param array<string, mixed> $query */
function captureTeamDashboardQuery(User $viewer, array $query = []): TeamDashboardQueryDTO
{
    $captured = null;

    partialMock(TeamDashboardWidgets::class, function (MockInterface $mock) use (&$captured) {
        $mock->shouldReceive('summary')->andReturnUsing(function (TeamDashboardQueryDTO $resolved) use (&$captured) {
            $captured = $resolved;

            return [];
        });
    });

    $url = teamDashboardUrl($viewer->currentOrganization, $query);

    actingAs($viewer);

    $page = get($url)->viewData('page');

    get($url, [
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'dashboard/team',
        'X-Inertia-Partial-Data'      => 'summary',
    ])->assertOk();

    app()->forgetInstance(TeamDashboardWidgets::class);

    expect($captured)->toBeInstanceOf(TeamDashboardQueryDTO::class);

    /** @var TeamDashboardQueryDTO $captured */
    return $captured;
}

/**
 * @param array<string, mixed> $query
 *
 * @return array<string, mixed>
 */
function teamDashboardProps(User $viewer, array $query = []): array
{
    /** @var array<string, mixed> $props */
    $props = actingAs($viewer)
        ->get(teamDashboardUrl($viewer->currentOrganization, $query))
        ->assertOk()
        ->viewData('page')['props'];

    return $props;
}

/**
 * @param array<int, array{value: string, label: string}> $options
 *
 * @return array<int, string>
 */
function teamOptionLabels(array $options): array
{
    return array_map(fn(array $option) => $option['label'], $options);
}

function teamMemberOn(Organization $organization, Project $project, string $name, string $role = DefaultOrganizationRoles::MEMBER): User
{
    $member = User::factory()->create(['name' => $name]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor($role)]);

    attachToProject($organization, $project, $member);

    return $member;
}

test('the filters default to empty when no query params are given', function () {
    $user = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();

    actingAs($user)
        ->get(teamDashboardUrl($user->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page
            ->where('filters.projects', [])
            ->where('filters.roles', [])
            ->where('filters.people', []));
});

test('the project filter accepts a project belonging to the current organization', function () {
    $user         = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();
    $organization = $user->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($user)
        ->get(teamDashboardUrl($organization, ['project' => [$project->id]]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.projects', [(string) $project->id]));
});

test('the project filter accepts a legacy scalar project param', function () {
    $user         = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();
    $organization = $user->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($user)
        ->get(teamDashboardUrl($organization, ['project' => $project->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('filters.projects', [(string) $project->id]));
});

test('the project filter drops a nonexistent or cross-organization project', function () {
    $user           = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();
    $organization   = $user->currentOrganization;
    $otherOrg       = Organization::factory()->create();
    $foreignProject = $otherOrg->run(fn() => Project::factory()->create());

    actingAs($user)
        ->get(teamDashboardUrl($organization, ['project' => $foreignProject->id]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.projects', []));

    actingAs($user)
        ->get(teamDashboardUrl($organization, ['project' => 999999]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.projects', []));
});

test('selecting multiple projects narrows the person options to members of any of them', function () {
    $user         = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();
    $organization = $user->currentOrganization;

    [$projectA, $projectB, $projectC] = $organization->run(fn() => Project::factory()->count(3)->create()->all());

    teamMemberOn($organization, $projectA, 'Member On A');
    teamMemberOn($organization, $projectB, 'Member On B');
    teamMemberOn($organization, $projectC, 'Member On C');

    actingAs($user)
        ->get(teamDashboardUrl($organization, ['project' => [$projectA->id, $projectB->id]]))
        ->assertInertia(fn(Assert $page) => $page->where(
            'personOptions.active',
            fn($active) => collect($active)->pluck('label')->contains('Member On A')
                && collect($active)->pluck('label')->contains('Member On B')
                && !collect($active)->pluck('label')->contains('Member On C')
        ));
});

test('the role filter accepts a built-in role slug', function (string $role) {
    $user = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();

    actingAs($user)
        ->get(teamDashboardUrl($user->currentOrganization, ['role' => [$role]]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.roles', [$role]));
})->with([
    DefaultOrganizationRoles::OWNER,
    DefaultOrganizationRoles::ADMIN,
    DefaultOrganizationRoles::MANAGER,
    DefaultOrganizationRoles::MEMBER,
]);

test('the role filter accepts a legacy scalar role param', function () {
    $user = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();

    actingAs($user)
        ->get(teamDashboardUrl($user->currentOrganization, ['role' => DefaultOrganizationRoles::MEMBER]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('filters.roles', [DefaultOrganizationRoles::MEMBER]));
});

test('the role filter drops the custom-role sentinel and unknown slugs', function (string $role) {
    $user = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();

    actingAs($user)
        ->get(teamDashboardUrl($user->currentOrganization, ['role' => [$role]]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.roles', []));
})->with([DefaultOrganizationRoles::CUSTOM, 'not-a-role']);

test('the role filter accepts an organization-defined custom role', function () {
    $user         = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();
    $organization = $user->currentOrganization;

    $slug = $organization->run(
        fn() => Role::factory()->create(['name' => 'Data Analyst', 'slug' => 'data-analyst-ab12'])->slug
    );

    $analyst = User::factory()->create(['name' => 'Data Analyst Person']);
    $organization->users()->attach($analyst, ['role_id' => $organization->roleIdFor($slug)]);

    actingAs($user)
        ->get(teamDashboardUrl($organization, ['role' => [$slug]]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('filters.roles', [$slug])
            ->where(
                'personOptions.active',
                fn($active) => collect($active)->pluck('label')->all() === ['Data Analyst Person']
            ));
});

test('the role filter drops invalid slugs and deduplicates valid ones', function () {
    $user = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();

    actingAs($user)
        ->get(teamDashboardUrl($user->currentOrganization, [
            'role' => [DefaultOrganizationRoles::MEMBER, DefaultOrganizationRoles::MEMBER, 'not-a-role'],
        ]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.roles', [DefaultOrganizationRoles::MEMBER]));
});

test('selecting multiple roles narrows the person options to members holding any of them', function () {
    $user         = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();
    $organization = $user->currentOrganization;

    $manager = User::factory()->create(['name' => 'Manager Person']);
    $member  = User::factory()->create(['name' => 'Member Person']);
    $admin   = User::factory()->create(['name' => 'Admin Person']);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    actingAs($user)
        ->get(teamDashboardUrl($organization, ['role' => [DefaultOrganizationRoles::MANAGER, DefaultOrganizationRoles::MEMBER]]))
        ->assertInertia(fn(Assert $page) => $page->where(
            'personOptions.active',
            fn($active) => collect($active)->pluck('label')->contains('Manager Person')
                && collect($active)->pluck('label')->contains('Member Person')
                && !collect($active)->pluck('label')->contains('Admin Person')
        ));
});

test('combining a project and role filter narrows to members matching both', function () {
    $user         = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();
    $organization = $user->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    teamMemberOn($organization, $project, 'Manager On Project', DefaultOrganizationRoles::MANAGER);
    teamMemberOn($organization, $project, 'Member On Project');

    $managerOffProject = User::factory()->create(['name' => 'Manager Off Project']);
    $organization->users()->attach($managerOffProject, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    actingAs($user)
        ->get(teamDashboardUrl($organization, ['project' => $project->id, 'role' => [DefaultOrganizationRoles::MANAGER]]))
        ->assertInertia(fn(Assert $page) => $page->where(
            'personOptions.active',
            fn($active) => collect($active)->pluck('label')->all() === ['Manager On Project']
        ));
});

test('the people filter accepts a member of the current organization, active or deactivated', function () {
    $user         = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();
    $organization = $user->currentOrganization;
    $member       = activeMemberOf($organization);

    actingAs($user)
        ->get(teamDashboardUrl($organization, ['people' => [$member->id]]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.people', [(string) $member->id]));

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    actingAs($user)
        ->get(teamDashboardUrl($organization, ['people' => [$member->id]]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.people', [(string) $member->id]));
});

test('the people filter accepts a legacy scalar people param', function () {
    $user         = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();
    $organization = $user->currentOrganization;
    $member       = activeMemberOf($organization);

    actingAs($user)
        ->get(teamDashboardUrl($organization, ['people' => $member->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('filters.people', [(string) $member->id]));
});

test('the people filter drops a nonexistent or cross-organization person', function () {
    $user          = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();
    $organization  = $user->currentOrganization;
    $foreignPerson = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();

    actingAs($user)
        ->get(teamDashboardUrl($organization, ['people' => [$foreignPerson->id]]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.people', []));

    actingAs($user)
        ->get(teamDashboardUrl($organization, ['people' => [999999]]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.people', []));

    expect(captureTeamDashboardQuery($user, ['people' => [$foreignPerson->id, 999999]])->peopleIds)->toBe([$user->id]);
});

test('the dashboard combines project, role and people filters simultaneously', function () {
    $user         = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();
    $organization = $user->currentOrganization;
    $project      = $organization->run(fn() => Project::factory()->create());
    $member       = teamMemberOn($organization, $project, 'Project Member');

    actingAs($user)
        ->get(teamDashboardUrl($organization, [
            'project' => $project->id,
            'role'    => [DefaultOrganizationRoles::MEMBER],
            'people'  => [$member->id],
        ]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('filters.projects', [(string) $project->id])
            ->where('filters.roles', [DefaultOrganizationRoles::MEMBER])
            ->where('filters.people', [(string) $member->id]));
});

test('the dashboard exposes project, role and person options shaped for the filter dropdowns', function () {
    $user         = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();
    $organization = $user->currentOrganization;
    $organization->run(fn() => Project::factory()->create(['name' => 'Website Redesign']));

    $activeMember      = User::factory()->create(['name' => 'Active Person']);
    $deactivatedMember = User::factory()->create(['name' => 'Deactivated Person']);
    $organization->users()->attach($activeMember, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $organization->users()->attach($deactivatedMember, [
        'role_id'        => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER),
        'deactivated_at' => now(),
    ]);

    actingAs($user)
        ->get(teamDashboardUrl($organization))
        ->assertInertia(fn(Assert $page) => $page
            ->has('projectOptions', 1)
            ->where('projectOptions.0.label', 'Website Redesign')
            ->has('roleOptions', 4)
            ->where(
                'roleOptions',
                fn($roles) => collect($roles)->pluck('value')->sort()->values()->all()
                    === collect(DefaultOrganizationRoles::builtIn())->sort()->values()->all()
            )
            ->where(
                'personOptions.active',
                fn($active) => collect($active)->pluck('label')->contains('Active Person')
                    && !collect($active)->pluck('label')->contains('Deactivated Person')
            )
            ->where(
                'personOptions.deactivated',
                fn($deactivated) => collect($deactivated)->pluck('label')->contains('Deactivated Person')
                    && !collect($deactivated)->pluck('label')->contains('Active Person')
            ));
});

test('roleOptions includes an organization-defined custom role', function () {
    $user         = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();
    $organization = $user->currentOrganization;

    $organization->run(
        fn() => Role::factory()->create(['name' => 'Data Analyst', 'slug' => 'data-analyst-ab12'])
    );

    actingAs($user)
        ->get(teamDashboardUrl($organization))
        ->assertInertia(fn(Assert $page) => $page
            ->has('roleOptions', 5)
            ->where(
                'roleOptions',
                fn($roles) => collect($roles)->pluck('value')->contains('data-analyst-ab12')
                    && collect($roles)->pluck('label')->contains('Data Analyst')
            ));
});

test('selecting a project narrows the person options to that project\'s members', function () {
    $user         = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();
    $organization = $user->currentOrganization;

    $project      = $organization->run(fn() => Project::factory()->create());
    $otherProject = $organization->run(fn() => Project::factory()->create());

    teamMemberOn($organization, $project, 'Project Member');
    teamMemberOn($organization, $otherProject, 'Unrelated Member');

    actingAs($user)
        ->get(teamDashboardUrl($organization, ['project' => $project->id]))
        ->assertInertia(fn(Assert $page) => $page->where(
            'personOptions.active',
            fn($active) => collect($active)->pluck('label')->contains('Project Member')
                && !collect($active)->pluck('label')->contains('Unrelated Member')
        ));
});

test('selecting a project drops a requested person who does not belong to it', function () {
    $user         = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();
    $organization = $user->currentOrganization;

    $project         = $organization->run(fn() => Project::factory()->create());
    $projectMember   = teamMemberOn($organization, $project, 'Project Member');
    $unrelatedPerson = activeMemberOf($organization);

    actingAs($user)
        ->get(teamDashboardUrl($organization, ['project' => $project->id, 'people' => [$unrelatedPerson->id]]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.people', []));

    actingAs($user)
        ->get(teamDashboardUrl($organization, ['project' => $project->id, 'people' => [$unrelatedPerson->id, $projectMember->id]]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.people', [(string) $projectMember->id]));
});

test('owners and workspace admins see every project and every member regardless of project membership', function (string $role) {
    $user         = User::factory()->withOrganization(role: $role)->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();
    $organization = $user->currentOrganization;

    $organization->run(fn() => Project::factory()->create(['name' => 'Project A']));
    $projectB = $organization->run(fn() => Project::factory()->create(['name' => 'Project B']));

    teamMemberOn($organization, $projectB, 'Unrelated Member');

    actingAs($user)
        ->get(teamDashboardUrl($organization))
        ->assertInertia(fn(Assert $page) => $page
            ->has('projectOptions', 2)
            ->where(
                'personOptions.active',
                fn($active) => collect($active)->pluck('label')->contains('Unrelated Member')
            )
            ->where('canFilterByRole', true));
})->with([DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::ADMIN]);

test('product managers only see projects they belong to and teammates who share those projects', function () {
    $manager      = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->create();
    $organization = $manager->currentOrganization;

    $sharedProject    = $organization->run(fn() => Project::factory()->create(['name' => 'Shared Project']));
    $unrelatedProject = $organization->run(fn() => Project::factory()->create(['name' => 'Unrelated Project']));

    attachToProject($organization, $sharedProject, $manager);
    teamMemberOn($organization, $sharedProject, 'Teammate');
    teamMemberOn($organization, $unrelatedProject, 'Stranger');

    actingAs($manager)
        ->get(teamDashboardUrl($organization))
        ->assertInertia(fn(Assert $page) => $page
            ->has('projectOptions', 1)
            ->where('projectOptions.0.label', 'Shared Project')
            ->where(
                'personOptions.active',
                fn($active) => collect($active)->pluck('label')->contains('Teammate')
                    && !collect($active)->pluck('label')->contains('Stranger')
            )
            ->where('canFilterByRole', false));
});

test('product managers cannot select a project or person outside their own projects via query params', function () {
    $manager      = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->create();
    $organization = $manager->currentOrganization;

    $unrelatedProject = $organization->run(fn() => Project::factory()->create());
    $stranger         = teamMemberOn($organization, $unrelatedProject, 'Stranger');

    actingAs($manager)
        ->get(teamDashboardUrl($organization, ['project' => $unrelatedProject->id, 'people' => [$stranger->id]]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('filters.projects', [])
            ->where('filters.people', []));
});

test('only owners and workspace admins can select a role via query params', function (string $role, bool $expectRoleApplied) {
    $user = User::factory()->withOrganization(role: $role)->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();

    actingAs($user)
        ->get(teamDashboardUrl($user->currentOrganization, ['role' => [DefaultOrganizationRoles::MEMBER]]))
        ->assertInertia(fn(Assert $page) => $page->where(
            'filters.roles',
            $expectRoleApplied ? [DefaultOrganizationRoles::MEMBER] : []
        ));
})->with([
    [DefaultOrganizationRoles::OWNER, true],
    [DefaultOrganizationRoles::ADMIN, true],
    [DefaultOrganizationRoles::MANAGER, false],
]);

test('the sections resolve against the filters visibility allowed, not the ones the url asked for', function () {
    $manager      = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->create();
    $organization = $manager->currentOrganization;

    $ownProject       = $organization->run(fn() => Project::factory()->create());
    $unrelatedProject = $organization->run(fn() => Project::factory()->create());

    attachToProject($organization, $ownProject, $manager);
    $teammate = teamMemberOn($organization, $ownProject, 'Teammate');
    $stranger = teamMemberOn($organization, $unrelatedProject, 'Stranger');

    $captured = captureTeamDashboardQuery($manager, [
        'project' => $unrelatedProject->id,
        'people'  => [$stranger->id],
        'role'    => [DefaultOrganizationRoles::ADMIN],
    ]);

    expect($captured->timeProjectIds)->toBe([$ownProject->id])
        ->and($captured->peopleIds)->toEqualCanonicalizing([$manager->id, $teammate->id]);
});

test('owners and admins read every project unless they filter, managers only their own', function () {
    $owner        = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();
    $organization = $owner->currentOrganization;
    $project      = $organization->run(fn() => Project::factory()->create());
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $manager->update(['current_organization_id' => $organization->id]);
    attachToProject($organization, $project, $manager);

    expect(captureTeamDashboardQuery($owner)->timeProjectIds)->toBeNull()
        ->and(captureTeamDashboardQuery($owner, ['project' => $project->id])->timeProjectIds)->toBe([$project->id])
        ->and(captureTeamDashboardQuery($manager)->timeProjectIds)->toBe([$project->id]);
});

test('the people default to every active offered member', function () {
    $owner        = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create(['name' => 'Olivia Owner']);
    $organization = $owner->currentOrganization;
    $active       = activeMemberOf($organization);
    $deactivated  = activeMemberOf($organization);
    $organization->users()->updateExistingPivot($deactivated->id, ['deactivated_at' => now()]);

    $captured = captureTeamDashboardQuery($owner);

    expect($captured->peopleIds)->toEqualCanonicalizing([$owner->id, $active->id])
        ->and($captured->peopleIds)->not->toContain($deactivated->id);

    expect(teamDashboardSlot($owner, 'summary')['peopleCount'])->toBe(2);
});

test('a requested subset of people is honored', function () {
    $owner        = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();
    $organization = $owner->currentOrganization;
    $first        = activeMemberOf($organization);
    activeMemberOf($organization);

    expect(captureTeamDashboardQuery($owner, ['people' => [$first->id]])->peopleIds)->toBe([$first->id])
        ->and(teamDashboardSlot($owner, 'summary', ['people' => [$first->id]])['peopleCount'])->toBe(1);
});

test('a deactivated member counts only when explicitly requested', function () {
    $owner        = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();
    $organization = $owner->currentOrganization;
    $deactivated  = activeMemberOf($organization);
    $organization->users()->updateExistingPivot($deactivated->id, ['deactivated_at' => now()]);

    expect(captureTeamDashboardQuery($owner)->peopleIds)->toBe([$owner->id])
        ->and(captureTeamDashboardQuery($owner, ['people' => [$owner->id, $deactivated->id]])->peopleIds)
        ->toEqualCanonicalizing([$owner->id, $deactivated->id]);
});

test('when every requested person is dropped the default applies', function () {
    $manager      = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->create();
    $organization = $manager->currentOrganization;

    $ownProject       = $organization->run(fn() => Project::factory()->create());
    $unrelatedProject = $organization->run(fn() => Project::factory()->create());

    attachToProject($organization, $ownProject, $manager);
    $teammate = teamMemberOn($organization, $ownProject, 'Teammate');
    $stranger = teamMemberOn($organization, $unrelatedProject, 'Stranger');

    $captured = captureTeamDashboardQuery($manager, ['people' => [$stranger->id]]);

    expect($captured->peopleIds)->toEqualCanonicalizing([$manager->id, $teammate->id]);
});

test('a manager reassigned to another project sees the new assignment and nothing of the old', function () {
    $manager      = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->create();
    $onAlpha      = User::factory()->create();
    $onBeta       = User::factory()->create();
    $organization = $manager->currentOrganization;
    $organization->users()->attach($onAlpha, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $organization->users()->attach($onBeta, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    [$alphaId, $betaId] = $organization->run(function () use ($manager, $onAlpha, $onBeta) {
        $alpha = Project::factory()->create(['name' => 'Alpha']);
        $beta  = Project::factory()->create(['name' => 'Beta']);

        DB::table('project_user')->insert([
            ['organization_id' => $alpha->organization_id, 'project_id' => $alpha->id, 'user_id' => $manager->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $alpha->organization_id, 'project_id' => $alpha->id, 'user_id' => $onAlpha->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $beta->organization_id, 'project_id' => $beta->id, 'user_id' => $onBeta->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        TimeEntry::factory()->forUser($onAlpha->id)->forProject($alpha)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($onBeta->id)->forProject($beta)->lasting(7200)->onDay(Carbon::today())->create();

        return [$alpha->id, $beta->id];
    });

    expect(teamOptionLabels(teamDashboardProps($manager)['projectOptions']))->toBe(['Alpha'])
        ->and(teamDashboardSlot($manager, 'summary')['trackedSeconds'])->toBe(3600);

    $organization->run(fn() => DB::table('project_user')
        ->where('user_id', $manager->id)
        ->where('project_id', $alphaId)
        ->update(['project_id' => $betaId]));

    $props = teamDashboardProps($manager);

    expect(teamOptionLabels($props['projectOptions']))->toBe(['Beta'])
        ->and(teamOptionLabels($props['personOptions']['active']))->toContain($onBeta->name)
        ->and(teamOptionLabels($props['personOptions']['active']))->not->toContain($onAlpha->name)
        ->and(teamDashboardSlot($manager, 'summary')['trackedSeconds'])->toBe(7200);
});
