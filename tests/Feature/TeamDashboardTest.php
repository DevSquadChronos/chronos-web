<?php

declare(strict_types = 1);

use App\Actions\Dashboard\RankTrackedTime;
use App\Enums\OrganizationPermission;
use App\Models\OrganizationUserPermissionOverride;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\Exceptions;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;

use function Pest\Laravel\actingAs;

test('managers open the team dashboard', function () {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->create();

    actingAs($user)
        ->get(teamDashboardUrl($user->currentOrganization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('dashboard/team'));
});

test('owners and workspace admins are sent from the team dashboard to the admin dashboard', function (string $role) {
    $user = User::factory()->withOrganization(role: $role)->create();

    actingAs($user)
        ->get(teamDashboardUrl($user->currentOrganization))
        ->assertRedirect(adminDashboardUrl($user->currentOrganization));

    actingAs($user)
        ->get(teamDashboardExportUrl($user->currentOrganization))
        ->assertRedirect(adminDashboardUrl($user->currentOrganization));
})->with([
    DefaultOrganizationRoles::OWNER,
    DefaultOrganizationRoles::ADMIN,
]);

test('a member is sent to their user dashboard and receives none of the team data', function (string $role) {
    $owner        = User::factory()->withOrganization()->create(['name' => 'Olivia Owner']);
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, $role);

    actingAs($member)
        ->get(teamDashboardUrl($organization))
        ->assertRedirect(userDashboardUrl($organization))
        ->assertDontSee('personOptions')
        ->assertDontSee('Olivia Owner');
})->with([
    'member'      => DefaultOrganizationRoles::MEMBER,
    'custom role' => DefaultOrganizationRoles::CUSTOM,
]);

test('a member granted the team dashboard permission opens it scoped to themselves', function () {
    $member = User::factory()
        ->withOrganization(role: DefaultOrganizationRoles::MEMBER)
        ->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)
        ->create();

    actingAs($member)
        ->get(teamDashboardUrl($member->currentOrganization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('dashboard/team')
            ->where('scope', 'self'));
});

test('a manager whose team dashboard permission is revoked is sent to their user dashboard', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);

    overrideOrganizationPermission($organization, $manager, OrganizationPermission::ViewTeamDashboard, granted: false);

    actingAs($manager)
        ->get(teamDashboardUrl($organization))
        ->assertRedirect(userDashboardUrl($organization));

    actingAs($manager)
        ->get(teamDashboardExportUrl($organization))
        ->assertRedirect(userDashboardUrl($organization));
});

test('the page sends the period, the window in the viewer timezone, the scope, the filters and the options', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 02:00:00', 'UTC'));

    $owner = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create([
        'name'     => 'Olivia Owner',
        'timezone' => 'America/Sao_Paulo',
        'avatar'   => 'https://example.com/olivia.png',
    ]);

    actingAs($owner)
        ->get(teamDashboardUrl($owner->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page
            ->where('period', 'today')
            ->where('window', [
                'startDate'   => '2026-10-06',
                'endDate'     => '2026-10-06',
                'isSingleDay' => true,
            ])
            ->where('timezone', 'America/Sao_Paulo')
            ->where('hasStoredTimezone', true)
            ->where('scope', 'organization')
            ->where('filters', ['projects' => [], 'roles' => [], 'people' => []])
            ->where('projectOptions', [])
            ->has('roleOptions', 4)
            ->where('personOptions', [
                'active' => [
                    ['value' => (string) $owner->id, 'label' => 'Olivia Owner', 'avatar' => 'https://example.com/olivia.png'],
                ],
                'deactivated' => [],
            ])
            ->where('canFilterByRole', true)
            ->where('canViewTeamScreencasts', true));
});

test('a viewer without a stored timezone is reported so the browser can save one', function () {
    $owner = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create(['timezone' => null]);

    actingAs($owner)
        ->get(teamDashboardUrl($owner->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page->where('hasStoredTimezone', false));
});

test('the scope and the role filter follow the viewer role', function (string $role, string $scope, bool $canFilterByRole) {
    $user = User::factory()->withOrganization(role: $role)->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();

    actingAs($user)
        ->get(teamDashboardUrl($user->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page
            ->where('scope', $scope)
            ->where('canFilterByRole', $canFilterByRole));
})->with([
    'owner'   => [DefaultOrganizationRoles::OWNER, 'organization', true],
    'admin'   => [DefaultOrganizationRoles::ADMIN, 'organization', true],
    'manager' => [DefaultOrganizationRoles::MANAGER, 'projects', false],
]);

test('the people sections share one deferred group and the others each get their own', function () {
    $owner = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();

    $page = actingAs($owner)
        ->get(teamDashboardUrl($owner->currentOrganization))
        ->assertOk()
        ->viewData('page');

    expect($page['deferredProps'])->toHaveKeys(['people', 'topProjects', 'topTasks', 'recentScreencasts'])
        ->and($page['deferredProps']['people'])->toEqualCanonicalizing(['summary', 'comparePeople', 'unusualActivity'])
        ->and($page['deferredProps']['topProjects'])->toBe(['topProjects'])
        ->and($page['deferredProps']['topTasks'])->toBe(['topTasks'])
        ->and($page['deferredProps']['recentScreencasts'])->toBe(['recentScreencasts']);

    foreach (['summary', 'comparePeople', 'unusualActivity', 'recentScreencasts', 'topProjects', 'topTasks'] as $slot) {
        expect($page['props'])->not->toHaveKey($slot);
    }
});

test('recent screencasts are only offered to a viewer who may see team screencasts', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    activeMemberOf($organization);

    overrideOrganizationPermission($organization, $admin, OrganizationPermission::ViewTeamDashboard, granted: true);

    $withPermission = actingAs($admin)->get(teamDashboardUrl($organization))->viewData('page');

    expect($withPermission['props']['canViewTeamScreencasts'])->toBeTrue()
        ->and($withPermission['deferredProps'])->toHaveKey('recentScreencasts');

    OrganizationUserPermissionOverride::forceCreate([
        'organization_id' => $organization->id,
        'user_id'         => $admin->id,
        'permission'      => OrganizationPermission::ViewTeamScreencasts,
        'granted'         => false,
    ]);

    $withoutPermission = actingAs($admin)->get(teamDashboardUrl($organization))->viewData('page');

    expect($withoutPermission['props']['canViewTeamScreencasts'])->toBeFalse()
        ->and($withoutPermission['deferredProps'])->not->toHaveKey('recentScreencasts');
});

test('a section whose resolver throws is rescued while the others still resolve', function () {
    $owner = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();

    Exceptions::fake();

    $this->partialMock(RankTrackedTime::class, function (MockInterface $mock) {
        $mock->shouldReceive('tasks')->andThrow(new RuntimeException('section exploded'));
    });

    $url  = teamDashboardUrl($owner->currentOrganization);
    $page = actingAs($owner)->get($url)->assertOk()->viewData('page');

    $rescued = actingAs($owner)
        ->withHeaders([
            'X-Inertia-Version'           => $page['version'],
            'X-Inertia-Partial-Component' => 'dashboard/team',
            'X-Inertia-Partial-Data'      => 'topTasks,topProjects',
        ])
        ->get($url)
        ->assertOk()
        ->viewData('page');

    expect($rescued['props'])->not->toHaveKey('topTasks')
        ->and($rescued['rescuedProps'])->toContain('topTasks')
        ->and($rescued['props']['topProjects'])->toBe(['totalSeconds' => 0, 'slices' => []]);

    Exceptions::assertReported(RuntimeException::class);
});

test('the team dashboard does not rewrite asset urls to the tenant asset route', function () {
    app(Vite::class)->useHotFile(storage_path('framework/testing/definitely-not-hot'));

    $owner = User::factory()->withOrganization()->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();

    actingAs($owner)
        ->get(teamDashboardUrl($owner->currentOrganization))
        ->assertOk()
        ->assertSee('/build/', false)
        ->assertDontSee('/tenancy/assets/', false);
});
