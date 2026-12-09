<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

/** @param  array<int, string>  $queries */
function sharedPropQueries(array $queries): int
{
    return queriesTouching($queries, 'notifications');
}

/** @param  array<int, string>  $queries */
function organizationListQueries(array $queries): int
{
    return count(array_filter($queries, fn(string $sql): bool => str_contains($sql, '`organizations`')
        && str_contains($sql, 'organization_user')
        && str_contains($sql, 'order by `name` asc')
        && !str_contains($sql, 'limit 1')));
}

/** @param  array<int, string>  $queries */
function roleLookupQueries(array $queries): int
{
    return count(array_filter(
        $queries,
        fn(string $sql): bool => preg_match('/from\s+["`]roles["`]/i', $sql) === 1
    ));
}

test('G1 a redirect response resolves no shared props', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($owner);

    $queries = capturedQueries(function () use ($organization, $project): void {
        post(
            route('projects.tasks.store', ['organization' => $organization->slug, 'project' => $project->id]),
            ['title' => 'A new task']
        )->assertRedirect();
    });

    expect(sharedPropQueries($queries))->toBe(0)
        ->and(organizationListQueries($queries))->toBe(0)
        ->and($queries)->toHaveCount(8);
});

test('G2 a partial reload resolves only the requested prop', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(fn() => Project::factory()->count(5)->create());

    actingAs($owner);

    get(route('projects.index', ['organization' => $organization->slug]))->assertOk();

    $queries = capturedQueries(function () use ($organization): void {
        get(
            route('projects.index', ['organization' => $organization->slug]),
            [
                'X-Inertia'                   => 'true',
                'X-Inertia-Version'           => (string) Inertia::getVersion(),
                'X-Inertia-Partial-Data'      => 'activeProjects',
                'X-Inertia-Partial-Component' => 'projects',
            ]
        )->assertOk();
    });

    expect(sharedPropQueries($queries))->toBe(0)
        ->and(organizationListQueries($queries))->toBe(0)
        ->and($queries)->toHaveCount(9);
});

test('G3 a full page load still delivers every shared prop', function (): void {
    $owner        = User::factory()->withOrganization('Alpha Org')->create();
    $organization = $owner->currentOrganization;

    $zeta = Organization::factory()->create(['name' => 'Zeta Org']);
    $zeta->users()->attach($owner, ['role_id' => $zeta->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    $definitions = DefaultOrganizationRoles::definitions();

    actingAs($owner)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->has('organizations', 2)
                ->where('organizations.0.name', 'Alpha Org')
                ->where('organizations.0.role', $definitions[DefaultOrganizationRoles::OWNER]['name'])
                ->where('organizations.1.name', 'Zeta Org')
                ->where('organizations.1.role', $definitions[DefaultOrganizationRoles::ADMIN]['name'])
                ->where('currentOrganizationId', $organization->id)
                ->where('can.organization.manageOrganization', true)
                ->has('notificationsCount')
        );
});

test('G4 the organization list is queried at most once per request', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner);

    $queries = capturedQueries(function () use ($organization): void {
        get(route('dashboard.index', ['organization' => $organization->slug]))->assertOk();
    });

    expect(organizationListQueries($queries))->toBe(1);
});

test('the project page reads the membership pivot exactly once', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $project = $organization->run(function () use ($member) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return $project;
    });

    actingAs($owner);

    $queries = capturedQueries(function () use ($organization, $project): void {
        get(route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]))->assertOk();
    });

    expect(queriesTouching($queries, 'project_user'))->toBe(1);
});

test('G5 role lookups do not grow with the number of organizations', function (): void {
    $single        = User::factory()->withOrganization()->create();
    $singleOrgSlug = $single->currentOrganization->slug;

    $many = User::factory()->withOrganization()->create();

    for ($i = 0; $i < 2; $i++) {
        $extra = Organization::factory()->create();
        $extra->users()->attach($many, ['role_id' => $extra->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    }

    $manyOrgSlug = $many->currentOrganization->slug;

    $lookups = function (int $userId, string $slug): int {
        actingAs(User::findOrFail($userId));

        return roleLookupQueries(capturedQueries(
            fn() => get(route('dashboard.index', ['organization' => $slug]))->assertOk()
        ));
    };

    $singleCold = $lookups($single->id, $singleOrgSlug);
    $manyCold   = $lookups($many->id, $manyOrgSlug);

    expect($manyCold)->toBeGreaterThan($singleCold);

    $singleWarm = $lookups($single->id, $singleOrgSlug);
    $manyWarm   = $lookups($many->id, $manyOrgSlug);

    expect($manyWarm)->toBe($singleWarm);
});
