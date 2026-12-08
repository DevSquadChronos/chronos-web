<?php

declare(strict_types = 1);

use App\Actions\Dashboard\UserDashboardWidgets;
use App\Enums\MonitoringScope;
use App\Enums\OrganizationPermission;
use App\Enums\ScreenshotInterval;
use App\Models\MonitoringSetting;
use App\Models\Project;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Exceptions;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;

use function Pest\Laravel\actingAs;

test('managers, developers and custom roles open the user dashboard', function (string $role): void {
    $user = User::factory()->withOrganization(role: $role)->create();

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('dashboard/user'));
})->with([
    DefaultOrganizationRoles::MANAGER,
    DefaultOrganizationRoles::MEMBER,
]);

test('owners are sent from the user dashboard to the company dashboard and workspace admins to the admin dashboard', function (string $role, string $destination): void {
    $user     = User::factory()->withOrganization(role: $role)->create();
    $expected = route($destination, ['organization' => $user->currentOrganization->slug]);

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization))
        ->assertRedirect($expected);

    actingAs($user)
        ->get(userDashboardExportUrl($user->currentOrganization))
        ->assertRedirect($expected);
})->with([
    'owner' => [DefaultOrganizationRoles::OWNER, 'dashboard.company'],
    'admin' => [DefaultOrganizationRoles::ADMIN, 'dashboard.admin'],
]);

test('a member whose user dashboard permission is revoked still opens the dashboard and its export', function (): void {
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

test('a developer signing in lands on the user dashboard', function (): void {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();

    actingAs($user)
        ->get(route('home'))
        ->assertRedirect(userDashboardUrl($user->currentOrganization));

    actingAs($user)
        ->followingRedirects()
        ->get(route('home'))
        ->assertInertia(fn(Assert $page) => $page->component('dashboard/user'));
});

test('an owner signing in lands on the company dashboard', function (): void {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->followingRedirects()
        ->get(route('home'))
        ->assertInertia(fn(Assert $page) => $page->component('dashboard/company'));
});

test('the page sends the period, the window in the user timezone and the viewer', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 02:00:00', 'UTC'));

    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create([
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
                'id'       => $user->id,
                'name'     => $user->name,
                'avatar'   => 'https://example.com/avatar.png',
                'role'     => 'Developer',
                'projects' => [],
            ]));
});

test('the viewer projects are the user active projects of the organization, by name', function (): void {
    $user         = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();
    $organization = $user->currentOrganization;

    [$zeta, $alpha, $archived] = $organization->run(fn() => [
        Project::factory()->create(['name' => 'Zeta']),
        Project::factory()->create(['name' => 'Alpha']),
        Project::factory()->archived()->create(['name' => 'Archived']),
        Project::factory()->create(['name' => 'Not mine']),
    ]);

    foreach ([$zeta, $alpha, $archived] as $project) {
        attachToProject($organization, $project, $user);
    }

    actingAs($user)
        ->get(userDashboardUrl($organization))
        ->assertInertia(fn(Assert $page) => $page->where('viewer.projects', ['Alpha', 'Zeta']));
});

test('a user on no project has no viewer projects', function (): void {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();

    $user->currentOrganization->run(fn() => Project::factory()->create());

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page->where('viewer.projects', []));
});

test('the page sends the tracker launch link', function (): void {
    config(['services.chronos_app.launch_uri' => 'custom://launch-test']);

    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page->where('tracker', [
            'launchUrl'                 => 'custom://launch-test',
            'screencastIntervalMinutes' => 10,
        ]));
});

test('the tracker launch link defaults to the chronos-app deep link', function (): void {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page->where('tracker.launchUrl', 'chronos-app://open'));
});

test('the screencast interval is the one that applies to the user', function (): void {
    $user         = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();
    $organization = $user->currentOrganization;

    $organization->run(fn() => MonitoringSetting::factory()->create([
        'scope_type'                  => MonitoringScope::User,
        'scope_id'                    => $user->id,
        'screenshot_interval_minutes' => ScreenshotInterval::FiveMinutes,
    ]));

    actingAs($user)
        ->get(userDashboardUrl($organization))
        ->assertInertia(fn(Assert $page) => $page->where('tracker.screencastIntervalMinutes', 5));
});

test('there is no screencast interval when screencast capture is off for the user', function (): void {
    $user         = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();
    $organization = $user->currentOrganization;

    $organization->run(fn() => MonitoringSetting::factory()->create(['screenshot_capture' => false]));

    actingAs($user)
        ->get(userDashboardUrl($organization))
        ->assertInertia(fn(Assert $page) => $page->where('tracker.screencastIntervalMinutes', null));
});

test('every section is deferred in its own group', function (): void {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();

    $page = actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization, ['period' => 'today']))
        ->assertOk()
        ->viewData('page');

    expect(array_keys($page['deferredProps']))
        ->toEqualCanonicalizing(['summary', 'timeline', 'recentScreencasts', 'topProjects', 'topTasks']);

    foreach ($page['deferredProps'] as $group => $props) {
        expect($props)->toBe([$group]);
    }
});

test('the timeline is not sent for a multi-day window', function (): void {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();

    $page = actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization, ['period' => '7d']))
        ->assertOk()
        ->viewData('page');

    expect($page['deferredProps'])->not->toHaveKey('timeline')
        ->and($page['props'])->not->toHaveKey('timeline');

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization, ['period' => '7d']))
        ->assertInertia(fn(Assert $page) => $page->reload(
            fn(Assert $reloaded) => $reloaded->missing('timeline'),
            only: 'timeline',
        ));
});

test('a one-day date range still gets the timeline', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 15:00:00', 'UTC'));

    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();

    $page = actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization, ['period' => 'range', 'start' => '2026-10-05', 'end' => '2026-10-05']))
        ->assertOk()
        ->viewData('page');

    expect($page['deferredProps'])->toHaveKey('timeline');
});

test('a section whose resolver throws is rescued instead of breaking the page', function (): void {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();

    Exceptions::fake();

    $this->partialMock(UserDashboardWidgets::class, function (MockInterface $mock): void {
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

test('the other sections still resolve while one of them is rescued', function (): void {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();

    Exceptions::fake();

    $this->partialMock(UserDashboardWidgets::class, function (MockInterface $mock): void {
        $mock->shouldReceive('summary')->andThrow(new RuntimeException('section exploded'));
    });

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page->loadDeferredProps(
            'timeline',
            fn(Assert $reloaded) => $reloaded->has('timeline'),
        ));
});

test('the team dashboard moved to its own route', function (): void {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->create();

    actingAs($user)
        ->get(teamDashboardUrl($user->currentOrganization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('dashboard/team'));
});

test('the user dashboard no longer carries the get-started checklist', function (): void {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page->missing('getStarted'));
});
