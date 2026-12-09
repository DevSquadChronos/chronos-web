<?php

declare(strict_types = 1);

use App\Actions\Dashboard\RankTrackedTime;
use App\Enums\DashboardScope;
use App\Enums\OrganizationPermission;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;

use function Pest\Laravel\actingAs;

test('managers open the team dashboard', function (): void {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->create();

    actingAs($user)
        ->get(teamDashboardUrl($user->currentOrganization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('dashboard/team'));
});

test('owners and workspace admins open the team dashboard and its export with the whole organization in scope', function (string $role): void {
    $user = User::factory()->withOrganization(role: $role)->create();

    actingAs($user)
        ->get(teamDashboardUrl($user->currentOrganization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('dashboard/team')
            ->where('scope', DashboardScope::Organization->value));

    actingAs($user)
        ->get(teamDashboardExportUrl($user->currentOrganization))
        ->assertOk();
})->with([
    'owner' => DefaultOrganizationRoles::OWNER,
    'admin' => DefaultOrganizationRoles::ADMIN,
]);

test('a member is sent to their user dashboard and receives none of the team data', function (string $role): void {
    $owner        = User::factory()->withOrganization()->create(['name' => 'Olivia Owner']);
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, $role);

    actingAs($member)
        ->get(teamDashboardUrl($organization))
        ->assertRedirect(userDashboardUrl($organization))
        ->assertDontSee('personOptions')
        ->assertDontSee('Olivia Owner');
})->with([
    'member' => DefaultOrganizationRoles::MEMBER,
]);

test('a member granted the team dashboard permission opens it scoped to themselves', function (): void {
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

test('a manager whose team dashboard permission is revoked is sent to the company dashboard', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);

    overrideOrganizationPermission($organization, $manager, OrganizationPermission::ViewTeamDashboard, granted: false);

    actingAs($manager)
        ->get(teamDashboardUrl($organization))
        ->assertRedirect(companyDashboardUrl($organization));

    actingAs($manager)
        ->get(teamDashboardExportUrl($organization))
        ->assertRedirect(companyDashboardUrl($organization));
});

test('the page sends the period, the window in the viewer timezone, the scope, the filters and the options', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 02:00:00', 'UTC'));

    $lead = teamLead([
        'name'     => 'Olivia Lead',
        'timezone' => 'America/Sao_Paulo',
        'avatar'   => 'https://example.com/olivia.png',
    ]);

    actingAs($lead)
        ->get(teamDashboardUrl($lead->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page
            ->where('period', 'today')
            ->where('window', [
                'startDate'   => '2026-10-06',
                'endDate'     => '2026-10-06',
                'isSingleDay' => true,
            ])
            ->where('timezone', 'America/Sao_Paulo')
            ->where('hasStoredTimezone', true)
            ->where('scope', 'projects')
            ->where('filters', ['projects' => [], 'roles' => [], 'people' => []])
            ->where('projectOptions', [])
            ->has('roleOptions', 4)
            ->where('personOptions', [
                'active' => [
                    ['value' => (string) $lead->id, 'label' => 'Olivia Lead', 'avatar' => 'https://example.com/olivia.png'],
                ],
                'deactivated' => [],
            ])
            ->where('canViewTeamScreencasts', false));
});

test('a viewer without a stored timezone is reported so the browser can save one', function (): void {
    $lead = teamLead(['timezone' => null]);

    actingAs($lead)
        ->get(teamDashboardUrl($lead->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page->where('hasStoredTimezone', false));
});

test('the scope follows the viewer role', function (string $role, string $scope): void {
    $user = User::factory()->withOrganization(role: $role)->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)->create();

    actingAs($user)
        ->get(teamDashboardUrl($user->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page->where('scope', $scope));
})->with([
    'manager' => [DefaultOrganizationRoles::MANAGER, 'projects'],
]);

test('a deferred widget request does not rebuild the filter options', function (): void {
    $lead = teamLead();
    leadEveryProject($lead);

    $url  = teamDashboardUrl($lead->currentOrganization);
    $page = actingAs($lead)->get($url)->assertInertia(fn(Assert $assert) => $assert->has('projectOptions')->has('roleOptions')->has('personOptions'))->viewData('page');

    DB::enableQueryLog();

    actingAs($lead)
        ->get($url, [
            'X-Inertia'                   => 'true',
            'X-Inertia-Version'           => $page['version'],
            'X-Inertia-Partial-Component' => 'dashboard/team',
            'X-Inertia-Partial-Data'      => 'topProjects',
        ])
        ->assertOk();

    $optionQueries = collect(DB::getQueryLog())->filter(fn(array $entry) => str_contains($entry['query'], 'select `slug`, `name` from `roles`') || str_contains($entry['query'], 'select `id`, `name` from `projects`'));

    DB::disableQueryLog();

    expect($optionQueries)->toBeEmpty();
});

test('the people sections share one deferred group and the others each get their own', function (): void {
    $lead = teamLead();
    activeMemberOf($lead->currentOrganization);

    leadEveryProject($lead);

    $page = actingAs($lead)
        ->get(teamDashboardUrl($lead->currentOrganization))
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

test('recent screencasts are only offered to a viewer who may see team screencasts', function (): void {
    $lead         = teamLead();
    $organization = $lead->currentOrganization;
    activeMemberOf($organization);

    leadEveryProject($lead);

    $withPermission = actingAs($lead)->get(teamDashboardUrl($organization))->viewData('page');

    expect($withPermission['props']['canViewTeamScreencasts'])->toBeTrue()
        ->and($withPermission['deferredProps'])->toHaveKey('recentScreencasts');

    overrideOrganizationPermission($organization, $lead, OrganizationPermission::ViewTeamScreencasts, granted: false);

    $withoutPermission = actingAs($lead)->get(teamDashboardUrl($organization))->viewData('page');

    expect($withoutPermission['props']['canViewTeamScreencasts'])->toBeFalse()
        ->and($withoutPermission['deferredProps'])->not->toHaveKey('recentScreencasts');
});

test('a section whose resolver throws is rescued while the others still resolve', function (): void {
    $lead = teamLead();

    Exceptions::fake();

    $this->partialMock(RankTrackedTime::class, function (MockInterface $mock): void {
        $mock->shouldReceive('tasks')->andThrow(new RuntimeException('section exploded'));
    });

    $url  = teamDashboardUrl($lead->currentOrganization);
    $page = actingAs($lead)->get($url)->assertOk()->viewData('page');

    $rescued = actingAs($lead)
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

test('the team dashboard does not rewrite asset urls to the tenant asset route', function (): void {
    app(Vite::class)->useHotFile(storage_path('framework/testing/definitely-not-hot'));

    $lead = teamLead();

    actingAs($lead)
        ->get(teamDashboardUrl($lead->currentOrganization))
        ->assertOk()
        ->assertSee('/build/', false)
        ->assertDontSee('/tenancy/assets/', false);
});

test('an owner of another organization cannot open this organization team dashboard', function (): void {
    $owner    = User::factory()->withOrganization()->create();
    $stranger = User::factory()->withOrganization()->create();

    actingAs($stranger)
        ->get(teamDashboardUrl($owner->currentOrganization))
        ->assertNotFound();
});

test('a member granted the team dashboard counts their own paid time off, like on their user dashboard', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 15:00:00', 'UTC'));

    $member = User::factory()
        ->withOrganization(role: DefaultOrganizationRoles::MEMBER)
        ->withOrganizationPermission(OrganizationPermission::ViewTeamDashboard)
        ->create(['timezone' => 'UTC']);
    $organization = $member->currentOrganization;

    userDashboardEntry($organization, $member, CarbonImmutable::parse('2026-10-06 09:00', 'UTC'), 1800);
    userDashboardEntry($organization, $member, CarbonImmutable::parse('2026-10-05 09:00', 'UTC'), 28800, ['project_id' => null]);

    expect(teamDashboardSlot($member, 'summary', ['period' => '7d'])['trackedSeconds'])->toBe(30600);
});
