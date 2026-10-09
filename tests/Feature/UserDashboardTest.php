<?php

declare(strict_types = 1);

use App\Actions\Dashboard\UserDashboardWidgets;
use App\Enums\OrganizationPermission;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Exceptions;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;

use function Pest\Laravel\actingAs;

test('every role opens the user dashboard', function (string $role) {
    $user = User::factory()->withOrganization(role: $role)->create();

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('dashboard/user'));
})->with([
    DefaultOrganizationRoles::OWNER,
    DefaultOrganizationRoles::ADMIN,
    DefaultOrganizationRoles::MANAGER,
    DefaultOrganizationRoles::MEMBER,
    DefaultOrganizationRoles::CUSTOM,
]);

test('a member whose user dashboard permission is revoked still opens the dashboard and its export', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    overrideOrganizationPermission($organization, $member, OrganizationPermission::ViewUserDashboard, granted: false);

    actingAs($member)
        ->get(userDashboardUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('dashboard/user'));

    actingAs($member)
        ->get(userDashboardExportUrl($organization))
        ->assertOk();
});

test('signing in lands on the user dashboard', function () {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('home'))
        ->assertRedirect(userDashboardUrl($user->currentOrganization));

    actingAs($user)
        ->followingRedirects()
        ->get(route('home'))
        ->assertInertia(fn(Assert $page) => $page->component('dashboard/user'));
});

test('the page sends the period, the window in the user timezone and the viewer', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 02:00:00', 'UTC'));

    $user = User::factory()->withOrganization()->create([
        'timezone' => 'America/Sao_Paulo',
        'avatar'   => 'https://example.com/avatar.png',
    ]);

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page
            ->where('period', 'today')
            ->where('window', [
                'startDate'   => '2026-10-06',
                'endDate'     => '2026-10-06',
                'isSingleDay' => true,
            ])
            ->where('timezone', 'America/Sao_Paulo')
            ->where('hasStoredTimezone', true)
            ->where('viewer', [
                'id'     => $user->id,
                'name'   => $user->name,
                'avatar' => 'https://example.com/avatar.png',
            ]));
});

test('every section is deferred in its own group', function () {
    $user = User::factory()->withOrganization()->create();

    $page = actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization))
        ->assertOk()
        ->viewData('page');

    expect(array_keys($page['deferredProps']))
        ->toEqualCanonicalizing(['summary', 'timeline', 'recentScreencasts', 'topProjects', 'topTasks']);

    foreach ($page['deferredProps'] as $group => $props) {
        expect($props)->toBe([$group]);
    }
});

test('a section whose resolver throws is rescued instead of breaking the page', function () {
    $user = User::factory()->withOrganization()->create();

    Exceptions::fake();

    $this->partialMock(UserDashboardWidgets::class, function (MockInterface $mock) {
        $mock->shouldReceive('summary')->andThrow(new RuntimeException('section exploded'));
    });

    $url  = userDashboardUrl($user->currentOrganization);
    $page = actingAs($user)->get($url)->assertOk()->viewData('page');

    $rescued = actingAs($user)
        ->withHeaders([
            'X-Inertia-Version'           => $page['version'],
            'X-Inertia-Partial-Component' => 'dashboard/user',
            'X-Inertia-Partial-Data'      => 'summary',
        ])
        ->get($url)
        ->assertOk()
        ->viewData('page');

    expect($rescued['props'])->not->toHaveKey('summary')
        ->and($rescued['rescuedProps'])->toContain('summary');

    Exceptions::assertReported(RuntimeException::class);
});

test('the other sections still resolve while one of them is rescued', function () {
    $user = User::factory()->withOrganization()->create();

    Exceptions::fake();

    $this->partialMock(UserDashboardWidgets::class, function (MockInterface $mock) {
        $mock->shouldReceive('summary')->andThrow(new RuntimeException('section exploded'));
    });

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page->loadDeferredProps(
            'timeline',
            fn(Assert $reloaded) => $reloaded->has('timeline'),
        ));
});

test('the team dashboard moved to its own route', function () {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(teamDashboardUrl($user->currentOrganization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('dashboard/team'));
});

test('the owner of a fresh organization gets the get-started checklist, a member does not', function (string $role, bool $hasChecklist) {
    $user = User::factory()->withOrganization(role: $role)->create();

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization))
        ->assertInertia(fn(Assert $page) => $hasChecklist
            ? $page->where('getStarted', [
                'projectCreated' => false,
                'taskAdded'      => false,
                'teamInvited'    => false,
                'dismissible'    => false,
            ])
            : $page->where('getStarted', null));
})->with([
    'owner'  => [DefaultOrganizationRoles::OWNER, true],
    'member' => [DefaultOrganizationRoles::MEMBER, false],
]);
