<?php

declare(strict_types = 1);

use App\Actions\Dashboard\DashboardWidgets;
use App\DTO\Dashboard\DashboardQueryDTO;
use App\Enums\DashboardScope;
use App\Enums\DashboardWidget;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\partialMock;

/**
 * @param array<string, mixed> $query
 */
function captureDashboardQuery(User $user, array $query = []): DashboardQueryDTO
{
    $captured = null;

    partialMock(DashboardWidgets::class, function (MockInterface $mock) use (&$captured) {
        $mock->shouldReceive('hoursPerDay')->andReturnUsing(function (DashboardQueryDTO $resolved) use (&$captured) {
            $captured = $resolved;

            return [];
        });
    });

    $url = route('dashboard.index', [
        'organization' => $user->currentOrganization->slug,
        ...$query,
    ]);

    actingAs($user);

    $page = get($url)->viewData('page');

    get($url, [
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'dashboard',
        'X-Inertia-Partial-Data'      => 'hoursPerDay',
    ])->assertOk();

    expect($captured)->toBeInstanceOf(DashboardQueryDTO::class);

    /** @var DashboardQueryDTO $captured */
    return $captured;
}

test('guests are redirected to the login page', function () {
    $organization = Organization::factory()->create();

    get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertRedirect(route('login'));
});

test('unverified users are redirected to verification notice', function () {
    $organization = Organization::factory()->create();
    $user         = User::factory()->unverified()->create();
    $organization->addOwner($user);

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertRedirect(route('verification.notice'));
});

test('an unknown organization slug is a 404, not a 500', function () {
    get('/not-a-real-slug/dashboard')
        ->assertNotFound();
});

test('users without an organization are redirected to onboarding', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->get(route('home'))
        ->assertRedirect(route('onboarding.organization.create'));
});

test('a user removed from their current organization is redirected to onboarding, not a 404', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $organization->users()->detach($user);

    actingAs($user)
        ->get(route('home'))
        ->assertRedirect(route('onboarding.organization.create'));
});

test('authenticated users can visit their organization dashboard', function () {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $user->currentOrganization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('dashboard'));
});

test('the dashboard exposes the tracker launch url from config', function () {
    config(['services.dtt_app.launch_uri' => 'dtt-app-test://open']);

    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $user->currentOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('tracker.launchUrl', 'dtt-app-test://open'));
});

test('the dashboard tracker download url is null when not configured', function (?string $downloadUrl) {
    config(['services.dtt_app.download_url' => $downloadUrl]);

    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $user->currentOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('tracker.downloadUrl', null));
})->with([
    'unset' => [null],
    'empty' => [''],
]);

test('the dashboard exposes the configured tracker download url', function () {
    config(['services.dtt_app.download_url' => 'https://example.com/chronos']);

    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $user->currentOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('tracker.downloadUrl', 'https://example.com/chronos'));
});

test('the dashboard defaults the range prop to 7 when no query param is given', function () {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $user->currentOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('range', 7));
});

test('the dashboard range prop accepts valid query param values', function (int $range) {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $user->currentOrganization->slug,
            'range'        => $range,
        ]))
        ->assertInertia(fn(Assert $page) => $page->where('range', $range));
})->with([7, 14, 30]);

test('the dashboard range prop falls back to 7 for invalid query param values', function (mixed $range) {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $user->currentOrganization->slug,
            'range'        => $range,
        ]))
        ->assertInertia(fn(Assert $page) => $page->where('range', 7));
})->with([99, 0, -7, 'abc']);

test('the dashboard filters default to null when no query params are given', function () {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $user->currentOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('filters.projects', [])
            ->where('filters.roles', [])
            ->where('filters.person', null));
});

test('the dashboard project filter accepts a project belonging to the current organization', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $organization->slug,
            'project'      => $project->id,
        ]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.projects', [(string) $project->id]));
});

test('the dashboard project filter accepts a legacy scalar project param', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $organization->slug,
            'project'      => $project->id,
        ]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('filters.projects', [(string) $project->id]));
});

test('the dashboard project filter falls back to null for a nonexistent or cross-organization project', function () {
    $user           = User::factory()->withOrganization()->create();
    $organization   = $user->currentOrganization;
    $otherOrg       = Organization::factory()->create();
    $foreignProject = $otherOrg->run(fn() => Project::factory()->create());

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $organization->slug,
            'project'      => $foreignProject->id,
        ]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.projects', []));

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $organization->slug,
            'project'      => 999999,
        ]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.projects', []));
});

test('selecting multiple projects narrows the person options to members of any of them', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $projectA = $organization->run(fn() => Project::factory()->create());
    $projectB = $organization->run(fn() => Project::factory()->create());
    $projectC = $organization->run(fn() => Project::factory()->create());

    $memberOnA = User::factory()->create(['name' => 'Member On A']);
    $memberOnB = User::factory()->create(['name' => 'Member On B']);
    $memberOnC = User::factory()->create(['name' => 'Member On C']);
    $organization->users()->attach($memberOnA, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $organization->users()->attach($memberOnB, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $organization->users()->attach($memberOnC, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $organization->run(fn() => DB::table('project_user')->insert([
        ['organization_id' => $projectA->organization_id, 'project_id' => $projectA->id, 'user_id' => $memberOnA->id, 'created_at' => now(), 'updated_at' => now()],
        ['organization_id' => $projectB->organization_id, 'project_id' => $projectB->id, 'user_id' => $memberOnB->id, 'created_at' => now(), 'updated_at' => now()],
        ['organization_id' => $projectC->organization_id, 'project_id' => $projectC->id, 'user_id' => $memberOnC->id, 'created_at' => now(), 'updated_at' => now()],
    ]));

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $organization->slug,
            'project'      => [$projectA->id, $projectB->id],
        ]))
        ->assertInertia(fn(Assert $page) => $page->where(
            'personOptions.active',
            fn($active) => collect($active)->pluck('label')->contains('Member On A')
                && collect($active)->pluck('label')->contains('Member On B')
                && !collect($active)->pluck('label')->contains('Member On C')
        ));
});

test('the dashboard role filter accepts a built-in role slug', function (string $role) {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $user->currentOrganization->slug,
            'role'         => [$role],
        ]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.roles', [$role]));
})->with([
    DefaultOrganizationRoles::OWNER,
    DefaultOrganizationRoles::ADMIN,
    DefaultOrganizationRoles::MANAGER,
    DefaultOrganizationRoles::MEMBER,
]);

test('the dashboard role filter accepts a legacy scalar role param', function () {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $user->currentOrganization->slug,
            'role'         => DefaultOrganizationRoles::MEMBER,
        ]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('filters.roles', [DefaultOrganizationRoles::MEMBER]));
});

test('the dashboard role filter drops the custom-role sentinel and unknown slugs', function (string $role) {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $user->currentOrganization->slug,
            'role'         => [$role],
        ]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.roles', []));
})->with([DefaultOrganizationRoles::CUSTOM, 'not-a-role']);

test('the dashboard role filter accepts an organization-defined custom role', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $slug = $organization->run(
        fn() => Role::factory()->create(['name' => 'Data Analyst', 'slug' => 'data-analyst-ab12'])->slug
    );

    $analyst = User::factory()->create(['name' => 'Data Analyst Person']);
    $organization->users()->attach($analyst, ['role_id' => $organization->roleIdFor($slug)]);

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $organization->slug,
            'role'         => [$slug],
        ]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('filters.roles', [$slug])
            ->where(
                'personOptions.active',
                fn($active) => collect($active)->pluck('label')->all() === ['Data Analyst Person']
            ));
});

test('the dashboard role filter drops invalid slugs and deduplicates valid ones', function () {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $user->currentOrganization->slug,
            'role'         => [DefaultOrganizationRoles::MEMBER, DefaultOrganizationRoles::MEMBER, 'not-a-role'],
        ]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.roles', [DefaultOrganizationRoles::MEMBER]));
});

test('selecting multiple roles narrows the person options to members holding any of them', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $manager = User::factory()->create(['name' => 'Manager Person']);
    $member  = User::factory()->create(['name' => 'Member Person']);
    $admin   = User::factory()->create(['name' => 'Admin Person']);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $organization->slug,
            'role'         => [DefaultOrganizationRoles::MANAGER, DefaultOrganizationRoles::MEMBER],
        ]))
        ->assertInertia(fn(Assert $page) => $page->where(
            'personOptions.active',
            fn($active) => collect($active)->pluck('label')->contains('Manager Person')
                && collect($active)->pluck('label')->contains('Member Person')
                && !collect($active)->pluck('label')->contains('Admin Person')
        ));
});

test('combining a project and role filter narrows to members matching both', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    $managerOnProject  = User::factory()->create(['name' => 'Manager On Project']);
    $managerOffProject = User::factory()->create(['name' => 'Manager Off Project']);
    $memberOnProject   = User::factory()->create(['name' => 'Member On Project']);
    $organization->users()->attach($managerOnProject, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);
    $organization->users()->attach($managerOffProject, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);
    $organization->users()->attach($memberOnProject, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $organization->run(fn() => DB::table('project_user')->insert([
        ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $managerOnProject->id, 'created_at' => now(), 'updated_at' => now()],
        ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $memberOnProject->id, 'created_at' => now(), 'updated_at' => now()],
    ]));

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $organization->slug,
            'project'      => $project->id,
            'role'         => [DefaultOrganizationRoles::MANAGER],
        ]))
        ->assertInertia(fn(Assert $page) => $page->where(
            'personOptions.active',
            fn($active) => collect($active)->pluck('label')->all() === ['Manager On Project']
        ));
});

test('the dashboard person filter accepts a member of the current organization, active or deactivated', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $member       = User::factory()->create();
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $organization->slug,
            'person'       => $member->id,
        ]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.person', (string) $member->id));

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $organization->slug,
            'person'       => $member->id,
        ]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.person', (string) $member->id));
});

test('the dashboard person filter falls back to null for a nonexistent or cross-organization person', function () {
    $user          = User::factory()->withOrganization()->create();
    $organization  = $user->currentOrganization;
    $foreignPerson = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $organization->slug,
            'person'       => $foreignPerson->id,
        ]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.person', null));

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $organization->slug,
            'person'       => 999999,
        ]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.person', null));
});

test('the dashboard combines project, role and person filters simultaneously', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $project      = $organization->run(fn() => Project::factory()->create());
    $member       = User::factory()->create();
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $organization->run(fn() => DB::table('project_user')->insert([
        'organization_id' => $project->organization_id,
        'project_id'      => $project->id,
        'user_id'         => $member->id,
        'created_at'      => now(),
        'updated_at'      => now(),
    ]));

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $organization->slug,
            'project'      => $project->id,
            'role'         => [DefaultOrganizationRoles::MEMBER],
            'person'       => $member->id,
        ]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('filters.projects', [(string) $project->id])
            ->where('filters.roles', [DefaultOrganizationRoles::MEMBER])
            ->where('filters.person', (string) $member->id));
});

test('the dashboard exposes project, role and person options shaped for the filter dropdowns', function () {
    $user         = User::factory()->withOrganization()->create();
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
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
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
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $organization->run(
        fn() => Role::factory()->create(['name' => 'Data Analyst', 'slug' => 'data-analyst-ab12'])
    );

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->has('roleOptions', 5)
            ->where(
                'roleOptions',
                fn($roles) => collect($roles)->pluck('value')->contains('data-analyst-ab12')
                    && collect($roles)->pluck('label')->contains('Data Analyst')
            ));
});

test('selecting a project narrows the person options to that project\'s members', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $project      = $organization->run(fn() => Project::factory()->create());
    $otherProject = $organization->run(fn() => Project::factory()->create());

    $projectMember   = User::factory()->create(['name' => 'Project Member']);
    $unrelatedMember = User::factory()->create(['name' => 'Unrelated Member']);
    $organization->users()->attach($projectMember, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $organization->users()->attach($unrelatedMember, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $organization->run(fn() => DB::table('project_user')->insert([
        ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $projectMember->id, 'created_at' => now(), 'updated_at' => now()],
        ['organization_id' => $otherProject->organization_id, 'project_id' => $otherProject->id, 'user_id' => $unrelatedMember->id, 'created_at' => now(), 'updated_at' => now()],
    ]));

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $organization->slug,
            'project'      => $project->id,
        ]))
        ->assertInertia(fn(Assert $page) => $page->where(
            'personOptions.active',
            fn($active) => collect($active)->pluck('label')->contains('Project Member')
                && !collect($active)->pluck('label')->contains('Unrelated Member')
        ));
});

test('selecting a project resets an already-selected person who does not belong to it', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $project         = $organization->run(fn() => Project::factory()->create());
    $unrelatedPerson = User::factory()->create();
    $organization->users()->attach($unrelatedPerson, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $organization->slug,
            'project'      => $project->id,
            'person'       => $unrelatedPerson->id,
        ]))
        ->assertInertia(fn(Assert $page) => $page->where('filters.person', null));
});

test('owners and workspace admins see every project and every member regardless of project membership', function (string $role) {
    $user         = User::factory()->withOrganization(role: $role)->create();
    $organization = $user->currentOrganization;

    $organization->run(fn() => Project::factory()->create(['name' => 'Project A']));
    $projectB = $organization->run(fn() => Project::factory()->create(['name' => 'Project B']));

    $unrelatedMember = User::factory()->create(['name' => 'Unrelated Member']);
    $organization->users()->attach($unrelatedMember, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $organization->run(fn() => DB::table('project_user')->insert([
        'organization_id' => $projectB->organization_id,
        'project_id'      => $projectB->id,
        'user_id'         => $unrelatedMember->id,
        'created_at'      => now(),
        'updated_at'      => now(),
    ]));

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->has('projectOptions', 2)
            ->where(
                'personOptions.active',
                fn($active) => collect($active)->pluck('label')->contains('Unrelated Member')
            )
            ->where('canFilterByPerson', true)
            ->where('canFilterByRole', true));
})->with([DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::ADMIN]);

test('product managers only see projects they belong to and teammates who share those projects', function () {
    $manager      = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->create();
    $organization = $manager->currentOrganization;

    $sharedProject    = $organization->run(fn() => Project::factory()->create(['name' => 'Shared Project']));
    $unrelatedProject = $organization->run(fn() => Project::factory()->create(['name' => 'Unrelated Project']));

    $teammate = User::factory()->create(['name' => 'Teammate']);
    $organization->users()->attach($teammate, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $stranger = User::factory()->create(['name' => 'Stranger']);
    $organization->users()->attach($stranger, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $organization->run(fn() => DB::table('project_user')->insert([
        ['organization_id' => $sharedProject->organization_id, 'project_id' => $sharedProject->id, 'user_id' => $manager->id, 'created_at' => now(), 'updated_at' => now()],
        ['organization_id' => $sharedProject->organization_id, 'project_id' => $sharedProject->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
        ['organization_id' => $unrelatedProject->organization_id, 'project_id' => $unrelatedProject->id, 'user_id' => $stranger->id, 'created_at' => now(), 'updated_at' => now()],
    ]));

    actingAs($manager)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->has('projectOptions', 1)
            ->where('projectOptions.0.label', 'Shared Project')
            ->where(
                'personOptions.active',
                fn($active) => collect($active)->pluck('label')->contains('Teammate')
                    && !collect($active)->pluck('label')->contains('Stranger')
            )
            ->where('canFilterByPerson', true)
            ->where('canFilterByRole', false));
});

test('developers only see their own projects and only themselves', function () {
    $developer    = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();
    $organization = $developer->currentOrganization;

    $ownProject   = $organization->run(fn() => Project::factory()->create(['name' => 'Own Project']));
    $otherProject = $organization->run(fn() => Project::factory()->create(['name' => 'Other Project']));

    $colleague = User::factory()->create(['name' => 'Colleague']);
    $organization->users()->attach($colleague, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $organization->run(fn() => DB::table('project_user')->insert([
        ['organization_id' => $ownProject->organization_id, 'project_id' => $ownProject->id, 'user_id' => $developer->id, 'created_at' => now(), 'updated_at' => now()],
        // Colleague shares the developer's own project, but a developer must never see teammates.
        ['organization_id' => $ownProject->organization_id, 'project_id' => $ownProject->id, 'user_id' => $colleague->id, 'created_at' => now(), 'updated_at' => now()],
        ['organization_id' => $otherProject->organization_id, 'project_id' => $otherProject->id, 'user_id' => $colleague->id, 'created_at' => now(), 'updated_at' => now()],
    ]));

    actingAs($developer)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->has('projectOptions', 1)
            ->where('projectOptions.0.label', 'Own Project')
            ->where('personOptions.active', fn($active) => collect($active)->pluck('label')->all() === [$developer->name])
            ->where('personOptions.deactivated', [])
            ->where('canFilterByPerson', false)
            ->where('canFilterByRole', false));
});

test('developers cannot select a project or person outside their own scope via query params', function () {
    $developer    = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();
    $organization = $developer->currentOrganization;

    $otherProject = $organization->run(fn() => Project::factory()->create());
    $colleague    = User::factory()->create();
    $organization->users()->attach($colleague, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($developer)
        ->get(route('dashboard.index', [
            'organization' => $organization->slug,
            'project'      => $otherProject->id,
            'person'       => $colleague->id,
        ]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('filters.projects', [])
            ->where('filters.person', null));
});

test('product managers cannot select a project or person outside their own projects via query params', function () {
    $manager      = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->create();
    $organization = $manager->currentOrganization;

    $unrelatedProject = $organization->run(fn() => Project::factory()->create());
    $stranger         = User::factory()->create();
    $organization->users()->attach($stranger, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $organization->run(fn() => DB::table('project_user')->insert([
        'organization_id' => $unrelatedProject->organization_id,
        'project_id'      => $unrelatedProject->id,
        'user_id'         => $stranger->id,
        'created_at'      => now(),
        'updated_at'      => now(),
    ]));

    actingAs($manager)
        ->get(route('dashboard.index', [
            'organization' => $organization->slug,
            'project'      => $unrelatedProject->id,
            'person'       => $stranger->id,
        ]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('filters.projects', [])
            ->where('filters.person', null));
});

test('only owners and workspace admins can select a role via query params', function (string $role, bool $expectRoleApplied) {
    $user = User::factory()->withOrganization(role: $role)->create();

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $user->currentOrganization->slug,
            'role'         => [DefaultOrganizationRoles::MEMBER],
        ]))
        ->assertInertia(fn(Assert $page) => $page->where(
            'filters.roles',
            $expectRoleApplied ? [DefaultOrganizationRoles::MEMBER] : []
        ));
})->with([
    [DefaultOrganizationRoles::OWNER, true],
    [DefaultOrganizationRoles::ADMIN, true],
    [DefaultOrganizationRoles::MANAGER, false],
    [DefaultOrganizationRoles::MEMBER, false],
]);

test('the dashboard does not rewrite asset urls to the tenant asset route', function () {
    // Force built-asset mode: with the Vite dev server's `public/hot` file
    // present (e.g. during local `pnpm dev`), asset() never resolves to a
    // /build/ path either way, which would make this assertion pass for the
    // wrong reason and let a regression back in unnoticed.
    app(Vite::class)->useHotFile(storage_path('framework/testing/definitely-not-hot'));

    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $user->currentOrganization->slug]))
        ->assertOk()
        ->assertSee('/build/', false)
        ->assertDontSee('/tenancy/assets/', false);
});

test('the dashboard states the visibility scope it resolved the data for', function (string $role, DashboardScope $scope) {
    $user = User::factory()->withOrganization(role: $role)->create();

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $user->currentOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('scope', $scope->value));
})->with([
    [DefaultOrganizationRoles::OWNER, DashboardScope::Organization],
    [DefaultOrganizationRoles::ADMIN, DashboardScope::Organization],
    [DefaultOrganizationRoles::MANAGER, DashboardScope::Projects],
    [DefaultOrganizationRoles::MEMBER, DashboardScope::Self],
]);

test('the widgets read organization wide when the caller is an owner or workspace admin', function (string $role) {
    $user = User::factory()->withOrganization(role: $role)->create();

    $captured = captureDashboardQuery($user);

    expect($captured->visibleProjectIds)->toBeNull()
        ->and($captured->visibleUserIds)->toBeNull();
})->with([DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::ADMIN]);

test('the widgets are confined to a product manager own projects and the members on them', function () {
    $manager      = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->create();
    $organization = $manager->currentOrganization;

    $teammate = User::factory()->create();
    $stranger = User::factory()->create();
    $organization->users()->attach($teammate, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $organization->users()->attach($stranger, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    [$ownProject, $otherProject] = $organization->run(function () use ($manager, $teammate, $stranger) {
        $own   = Project::factory()->create();
        $other = Project::factory()->create();

        DB::table('project_user')->insert([
            ['organization_id' => $own->organization_id, 'project_id' => $own->id, 'user_id' => $manager->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $own->organization_id, 'project_id' => $own->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $other->organization_id, 'project_id' => $other->id, 'user_id' => $stranger->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        return [$own->id, $other->id];
    });

    $captured = captureDashboardQuery($manager);

    expect($captured->visibleProjectIds)->toBe([$ownProject])
        ->and($captured->visibleProjectIds)->not->toContain($otherProject)
        ->and($captured->visibleUserIds)->toContain($manager->id, $teammate->id)
        ->and($captured->visibleUserIds)->not->toContain($stranger->id);
});

test('a project the developer worked on joins their visible projects even without membership', function () {
    $developer    = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();
    $organization = $developer->currentOrganization;

    [$assignedId, $workedId] = $organization->run(function () use ($developer) {
        $assigned = Project::factory()->create(['name' => 'Assigned']);
        $worked   = Project::factory()->create(['name' => 'Worked On']);

        DB::table('project_user')->insert([
            'organization_id' => $assigned->organization_id,
            'project_id'      => $assigned->id,
            'user_id'         => $developer->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        TimeEntry::factory()->forUser($developer->id)->forProject($worked)
            ->lasting(3600)->onDay(Carbon::today())->create();

        return [$assigned->id, $worked->id];
    });

    $captured = captureDashboardQuery($developer);

    expect($captured->visibleProjectIds)->toContain($assignedId, $workedId);

    $props = actingAs($developer)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->viewData('page')['props'];

    expect(collect($props['projectOptions'])->pluck('label')->sort()->values()->all())
        ->toBe(['Assigned', 'Worked On']);
});

test('the widgets are confined to a developer own tracked time', function () {
    $developer    = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();
    $organization = $developer->currentOrganization;

    $teammate = User::factory()->create();
    $organization->users()->attach($teammate, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $projectId = $organization->run(function () use ($developer, $teammate) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $developer->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        return $project->id;
    });

    $captured = captureDashboardQuery($developer);

    expect($captured->visibleProjectIds)->toBe([$projectId])
        ->and($captured->visibleUserIds)->toBe([$developer->id]);
});

test('the dashboard defers every widget slot instead of resolving them on first load', function () {
    $user = User::factory()->withOrganization()->create();

    $response = actingAs($user)
        ->get(route('dashboard.index', ['organization' => $user->currentOrganization->slug]))
        ->assertOk();

    $page = $response->viewData('page');

    foreach (DashboardWidget::slots() as $slot) {
        expect($page['props'])->not->toHaveKey($slot);
    }

    expect(array_keys($page['deferredProps']))->toEqualCanonicalizing(DashboardWidget::slots());
});

test('a developer never receives the widgets that describe other people', function () {
    $developer = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();

    $page = actingAs($developer)
        ->get(route('dashboard.index', ['organization' => $developer->currentOrganization->slug]))
        ->assertOk()
        ->viewData('page');

    $withheld = [
        DashboardWidget::ActiveProjects->value,
        DashboardWidget::TeamMembers->value,
        DashboardWidget::TeamActivity->value,
    ];

    foreach ($withheld as $slot) {
        expect($page['props'])->not->toHaveKey($slot)
            ->and($page['deferredProps'])->not->toHaveKey($slot);
    }

    expect(array_keys($page['deferredProps']))
        ->toEqualCanonicalizing(array_values(array_diff(DashboardWidget::slots(), $withheld)));
});

test('owners, workspace admins and product managers still receive every widget slot', function (string $role) {
    $user = User::factory()->withOrganization(role: $role)->create();

    $page = actingAs($user)
        ->get(route('dashboard.index', ['organization' => $user->currentOrganization->slug]))
        ->assertOk()
        ->viewData('page');

    expect(array_keys($page['deferredProps']))->toEqualCanonicalizing(DashboardWidget::slots());
})->with([
    DefaultOrganizationRoles::OWNER,
    DefaultOrganizationRoles::ADMIN,
    DefaultOrganizationRoles::MANAGER,
]);

test('each widget slot resolves in its own deferred group', function () {
    $user = User::factory()->withOrganization()->create();

    $response = actingAs($user)
        ->get(route('dashboard.index', ['organization' => $user->currentOrganization->slug]));

    foreach ($response->viewData('page')['deferredProps'] as $group => $props) {
        expect($props)->toBe([$group]);
    }
});

test('a partial reload resolves a single widget slot', function (string $slot) {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $user->currentOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page->loadDeferredProps(
            $slot,
            fn(Assert $reloaded) => $reloaded->has($slot),
        ));
})->with(DashboardWidget::slots());

test('a widget whose resolver throws is rescued instead of breaking the page', function () {
    $user = User::factory()->withOrganization()->create();

    Exceptions::fake();

    $this->partialMock(DashboardWidgets::class, function (MockInterface $mock) {
        $mock->shouldReceive('totalTracked')->andThrow(new RuntimeException('widget exploded'));
    });

    $url = route('dashboard.index', ['organization' => $user->currentOrganization->slug]);

    $page = actingAs($user)->get($url)->assertOk()->viewData('page');

    $rescued = actingAs($user)
        ->withHeaders([
            'X-Inertia-Version'           => $page['version'],
            'X-Inertia-Partial-Component' => 'dashboard',
            'X-Inertia-Partial-Data'      => 'totalTracked',
        ])
        ->get($url)
        ->assertOk()
        ->viewData('page');

    expect($rescued['props'])->not->toHaveKey('totalTracked')
        ->and($rescued['rescuedProps'])->toContain('totalTracked');

    Exceptions::assertReported(RuntimeException::class);
});

test('the other widgets still resolve while one of them is rescued', function () {
    $user = User::factory()->withOrganization()->create();

    Exceptions::fake();

    $this->partialMock(DashboardWidgets::class, function (MockInterface $mock) {
        $mock->shouldReceive('totalTracked')->andThrow(new RuntimeException('widget exploded'));
    });

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $user->currentOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page->loadDeferredProps(
            'hoursPerDay',
            fn(Assert $reloaded) => $reloaded->has('hoursPerDay'),
        ));
});

test('every widget resolves against the same range and filters the page reports', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $project      = $organization->run(fn() => Project::factory()->create());

    $captured = null;

    $this->partialMock(DashboardWidgets::class, function (MockInterface $mock) use (&$captured) {
        $mock->shouldReceive('hoursPerDay')->andReturnUsing(function (DashboardQueryDTO $query) use (&$captured) {
            $captured = $query;

            return [];
        });
    });

    $url = route('dashboard.index', [
        'organization' => $organization->slug,
        'range'        => 30,
        'project'      => $project->id,
    ]);

    $page = actingAs($user)->get($url)->viewData('page');

    actingAs($user)
        ->withHeaders([
            'X-Inertia-Version'           => $page['version'],
            'X-Inertia-Partial-Component' => 'dashboard',
            'X-Inertia-Partial-Data'      => 'hoursPerDay',
        ])
        ->get($url)
        ->assertOk();

    expect($captured)->toBeInstanceOf(DashboardQueryDTO::class)
        ->and($captured->range)->toBe(30)
        ->and($captured->projectIds)->toBe([$project->id])
        ->and($page['props']['range'])->toBe(30)
        ->and($page['props']['filters']['projects'])->toBe([(string) $project->id]);
});

test('the widgets resolve against the filters visibility allowed, not the ones the url asked for', function () {
    $developer    = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();
    $organization = $developer->currentOrganization;

    $otherProject = $organization->run(fn() => Project::factory()->create());
    $colleague    = User::factory()->create();
    $organization->users()->attach($colleague, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $captured = captureDashboardQuery($developer, [
        'project' => $otherProject->id,
        'person'  => $colleague->id,
        'role'    => [DefaultOrganizationRoles::ADMIN],
    ]);

    expect($captured->projectIds)->toBeNull()
        ->and($captured->userId)->toBeNull()
        ->and($captured->roleSlugs)->toBeNull();
});

/**
 * @param array<string, mixed> $query
 *
 * @return array<string, mixed>
 */
function dashboardPageFor(User $user, array $query = []): array
{
    /** @var array<string, mixed> $page */
    $page = actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $user->currentOrganization->slug,
            ...$query,
        ]))
        ->assertOk()
        ->viewData('page');

    return $page;
}

/** @return array<string, mixed> */
function dashboardPartialFor(User $user, string $slot): array
{
    $url = route('dashboard.index', ['organization' => $user->currentOrganization->slug]);

    actingAs($user);

    $page = get($url)->viewData('page');

    /** @var array<string, mixed> $partial */
    $partial = get($url, [
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'dashboard',
        'X-Inertia-Partial-Data'      => $slot,
    ])->assertOk()->viewData('page');

    return $partial;
}

/**
 * @param array<int, array{value: string, label: string}> $options
 *
 * @return array<int, string>
 */
function optionLabels(array $options): array
{
    return array_map(fn(array $option) => $option['label'], $options);
}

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

    expect(optionLabels(dashboardPageFor($manager)['props']['projectOptions']))->toBe(['Alpha'])
        ->and(dashboardPartialFor($manager, 'totalTracked')['props']['totalTracked']['hours'])->toBe(1.0);

    $organization->run(fn() => DB::table('project_user')
        ->where('user_id', $manager->id)
        ->where('project_id', $alphaId)
        ->update(['project_id' => $betaId]));

    $page = dashboardPageFor($manager);

    expect(optionLabels($page['props']['projectOptions']))->toBe(['Beta'])
        ->and(optionLabels($page['props']['personOptions']['active']))->toContain($onBeta->name)
        ->and(optionLabels($page['props']['personOptions']['active']))->not->toContain($onAlpha->name)
        ->and(dashboardPartialFor($manager, 'totalTracked')['props']['totalTracked']['hours'])->toBe(2.0);
});

test('a developer removed from every project keeps their own tracked history and nothing else', function () {
    $developer    = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();
    $teammate     = User::factory()->create();
    $organization = $developer->currentOrganization;
    $organization->users()->attach($teammate, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $organization->run(function () use ($developer, $teammate) {
        $worked = Project::factory()->create(['name' => 'Worked']);
        $other  = Project::factory()->create(['name' => 'Other']);

        DB::table('project_user')->insert([
            ['organization_id' => $worked->organization_id, 'project_id' => $worked->id, 'user_id' => $developer->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $other->organization_id, 'project_id' => $other->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        TimeEntry::factory()->forUser($developer->id)->forProject($worked)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($teammate->id)->forProject($other)->lasting(7200)->onDay(Carbon::today())->create();
    });

    expect(optionLabels(dashboardPageFor($developer)['props']['projectOptions']))->toBe(['Worked']);

    $organization->run(fn() => DB::table('project_user')->where('user_id', $developer->id)->delete());

    expect(optionLabels(dashboardPageFor($developer)['props']['projectOptions']))->toBe(['Worked'])
        ->and(dashboardPartialFor($developer, 'totalTracked')['props']['totalTracked'])->toBe(['hours' => 1.0]);
});

test('each scope receives exactly the widget slots it is entitled to', function (string $role, DashboardScope $scope) {
    $user = User::factory()->withOrganization(role: $role)->create();
    $page = dashboardPageFor($user);

    $expected = array_map(
        fn(DashboardWidget $widget) => $widget->value,
        DashboardWidget::visibleIn($scope)
    );

    expect($page['props']['scope'])->toBe($scope)
        ->and(array_keys($page['deferredProps']))->toEqualCanonicalizing($expected);
})->with([
    [DefaultOrganizationRoles::OWNER, DashboardScope::Organization],
    [DefaultOrganizationRoles::ADMIN, DashboardScope::Organization],
    [DefaultOrganizationRoles::MANAGER, DashboardScope::Projects],
    [DefaultOrganizationRoles::MEMBER, DashboardScope::Self],
]);

test('naming a slot self scope is denied does not produce it', function (string $slot) {
    $developer = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();

    $page = dashboardPartialFor($developer, $slot);

    expect($page['props'])->not->toHaveKey($slot)
        ->and($page['deferredProps'] ?? [])->not->toHaveKey($slot);
})->with([
    DashboardWidget::ActiveProjects->value,
    DashboardWidget::TeamMembers->value,
    DashboardWidget::TeamActivity->value,
]);

test('the get started checklist reflects an organization with nothing set up yet', function () {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $user->currentOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('getStarted.projectCreated', false)
            ->where('getStarted.taskAdded', false)
            ->where('getStarted.teamInvited', false));
});

test('the get started checklist marks steps done as the organization fills them in', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $organization->run(function () {
        Project::factory()->create();
    });

    OrganizationInvitation::factory()->create(['organization_id' => $organization->id]);

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('getStarted.projectCreated', true)
            ->where('getStarted.taskAdded', false)
            ->where('getStarted.teamInvited', true));
});

test('the get started checklist marks a task as done once one exists', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $organization->run(function () {
        Task::factory()->create();
    });

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('getStarted.taskAdded', true));
});

test('the get started checklist counts a second member as an invited team', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('getStarted.teamInvited', true));
});

test('the get started checklist is hidden from members who are not the organization owner', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    actingAs($admin)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('getStarted', null));
});

function completeGetStartedSteps(Organization $organization): void
{
    $organization->run(function () {
        Project::factory()->create();
        Task::factory()->create();
    });

    OrganizationInvitation::factory()->create(['organization_id' => $organization->id]);
}

function dismissGetStartedUrl(Organization $organization): string
{
    return route('dashboard.getStarted.destroy', ['organization' => $organization->slug]);
}

test('the get started checklist is not dismissible while a step is outstanding', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('getStarted.dismissible', false));
});

test('the get started checklist becomes dismissible once every step is done', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    completeGetStartedSteps($organization);

    actingAs($owner)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('getStarted.dismissible', true));
});

test('dismissing the checklist hides it, and it stays hidden on later visits', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    completeGetStartedSteps($organization);

    actingAs($owner)->delete(dismissGetStartedUrl($organization))->assertRedirect();

    actingAs($owner)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('getStarted', null));
});

test('dismissing the checklist in one organization leaves another one alone', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $other = Organization::factory()->create();
    $other->addOwner($owner);

    completeGetStartedSteps($organization);

    actingAs($owner)->delete(dismissGetStartedUrl($organization))->assertRedirect();

    actingAs($owner)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('getStarted', null));

    actingAs($owner)
        ->get(route('dashboard.index', ['organization' => $other->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('getStarted.projectCreated', false));
});

test('a dismissed checklist stays dismissed even when a finished step becomes undone', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    completeGetStartedSteps($organization);

    actingAs($owner)->delete(dismissGetStartedUrl($organization))->assertRedirect();

    $organization->run(fn() => Project::query()->delete());

    actingAs($owner)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('getStarted', null));
});

test('a member who is not the owner cannot dismiss the checklist', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    completeGetStartedSteps($organization);

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    actingAs($admin)->delete(dismissGetStartedUrl($organization))->assertForbidden();
});

test('an owner cannot dismiss a checklist that still has a step outstanding', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)->delete(dismissGetStartedUrl($organization))->assertForbidden();

    $membership = App\Models\OrganizationUser::query()->forMember($organization, $owner)->first();

    expect($membership->get_started_dismissed_at)->toBeNull();
});

test('dismissing twice is harmless and records a single moment', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    completeGetStartedSteps($organization);

    actingAs($owner)->delete(dismissGetStartedUrl($organization))->assertRedirect();

    $firstDismissal = App\Models\OrganizationUser::query()
        ->forMember($organization, $owner)
        ->first()
        ->get_started_dismissed_at;

    expect($firstDismissal)->not->toBeNull();

    actingAs($owner)->delete(dismissGetStartedUrl($organization))->assertRedirect();

    $secondDismissal = App\Models\OrganizationUser::query()
        ->forMember($organization, $owner)
        ->first()
        ->get_started_dismissed_at;

    expect($secondDismissal->equalTo($firstDismissal))->toBeTrue();
});
