<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\GoogleCalendarConnection;
use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\Project;
use App\Models\Role;
use App\Models\TimeDoctorConnection;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

pest()->use(Tests\Concerns\InteractsWithTimeDoctor::class);

dataset('integration pages', [
    'catalog'   => ['integrations.index', 'organization-settings/integrations'],
    'jira page' => ['integrations.jira.show', 'organization-settings/jira-integration'],
]);

test('the owner sees the catalog with jira not connected', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(route('integrations.index', ['organization' => $owner->currentOrganization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('organization-settings/integrations')->where('jiraConnected', false));
});

test('the owner sees the jira page with jira not connected', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(route('integrations.jira.show', ['organization' => $owner->currentOrganization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('organization-settings/jira-integration')
            ->where('jira', null)
            ->where('jiraProjects', [])
            ->where('chronosProjects', []));
});

test('a workspace admin sees the page', function (string $routeName, string $component): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs(activeMemberOf($organization, DefaultOrganizationRoles::ADMIN))
        ->get(route($routeName, ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component($component));
})->with('integration pages');

test('the catalog shows jira as connected once the organization has a jira connection', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(fn() => JiraConnection::factory()->create(['connected_by_user_id' => $owner->id]));

    actingAs($owner)
        ->get(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('jiraConnected', true));
});

test('the jira page shows the connection and its projects without credentials', function (): void {
    $owner        = User::factory()->withOrganization()->create(['name' => 'Tracy Nice']);
    $organization = $owner->currentOrganization;

    $projects = $organization->run(function () use ($owner) {
        $connection = JiraConnection::factory()->synced()->create([
            'connected_by_user_id' => $owner->id,
            'site'                 => 'devsquad.atlassian.net',
            'access_token'         => 'secret-access',
            'refresh_token'        => 'secret-refresh',
        ]);

        return [
            JiraProject::factory()->for($connection)->create(['key' => 'WEB', 'name' => 'Website']),
            JiraProject::factory()->for($connection)->newlySynced()->create(['key' => 'API', 'name' => 'Api platform']),
        ];
    });

    $response = actingAs($owner)
        ->get(route('integrations.jira.show', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('jira', 6)
            ->where('jira.site', 'devsquad.atlassian.net')
            ->where('jira.connectedBy', 'Tracy Nice')
            ->where('jira.syncStatus', 'completed')
            ->where('jira.lastSyncError', null)
            ->whereType('jira.connectedAt', 'string')
            ->whereType('jira.lastSyncedAt', 'string')
            ->where('jiraProjects', [
                ['id' => $projects[1]->id, 'key' => 'API', 'name' => 'Api platform', 'isNew' => true, 'chronosProjectId' => null, 'hoursPerPoint' => null],
                ['id' => $projects[0]->id, 'key' => 'WEB', 'name' => 'Website', 'isNew' => false, 'chronosProjectId' => null, 'hoursPerPoint' => null],
            ]));

    $props = $response->viewData('page')['props'];

    expect(json_encode([$props['jira'], $props['jiraProjects']]))->not->toContain('secret-access')
        ->not->toContain('secret-refresh')
        ->not->toContain('cloud_id')
        ->not->toContain('organization_id');
});

test('the jira page lists unlinked projects first and every chronos project as a link option', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    [$redesign, $archived] = $organization->run(function () {
        $redesign   = Project::factory()->create(['name' => 'Chronos Redesign']);
        $archived   = Project::factory()->archived()->create(['name' => 'Archive me']);
        $connection = JiraConnection::factory()->synced()->create();
        Project::factory()->create(['name' => Project::CALENDAR_NAME, 'is_calendar' => true]);

        JiraProject::factory()->for($connection)->linkedTo($redesign)->create(['key' => 'API', 'name' => 'Api platform']);
        JiraProject::factory()->for($connection)->create(['key' => 'WEB', 'name' => 'Website']);
        JiraProject::factory()->for($connection)->linkedTo($archived)->create(['key' => 'BIL', 'name' => 'Billing']);
        JiraProject::factory()->for($connection)->create(['key' => 'MOB', 'name' => 'Mobile app']);

        return [$redesign, $archived];
    });

    actingAs($owner)
        ->get(route('integrations.jira.show', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('jiraProjects.0.key', 'MOB')
            ->where('jiraProjects.1.key', 'WEB')
            ->where('jiraProjects.2.key', 'API')
            ->where('jiraProjects.3.key', 'BIL')
            ->where('jiraProjects.0.chronosProjectId', null)
            ->where('jiraProjects.2.chronosProjectId', $redesign->id)
            ->where('jiraProjects.3.chronosProjectId', $archived->id)
            ->where('chronosProjects', [
                ['id' => $archived->id, 'name' => 'Archive me', 'archived' => true],
                ['id' => $redesign->id, 'name' => 'Chronos Redesign', 'archived' => false],
            ]));
});

test('the catalog shows time doctor as not connected', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(route('integrations.index', ['organization' => $owner->currentOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('timeDoctor', null)->where('timeDoctorCompanies', null));
});

test('the catalog shows the time doctor connection without credentials', function (): void {
    $owner        = User::factory()->withOrganization()->create(['name' => 'Tracy Nice']);
    $organization = $owner->currentOrganization;

    $connection = $organization->run(fn() => TimeDoctorConnection::factory()->create([
        'connected_by_user_id' => $owner->id,
        'company_name'         => 'Acme',
        'email'                => 'secret-login@example.com',
        'password'             => 'secret-password',
        'token'                => 'secret-token',
    ]));

    $url = route('integrations.index', ['organization' => $organization->slug]);

    $response = actingAs($owner)->get($url)->assertInertia(fn(Assert $page) => $page
        ->has('timeDoctor', 5)
        ->where('timeDoctor.companyName', 'Acme')
        ->where('timeDoctor.connectedBy', 'Tracy Nice')
        ->where('timeDoctor.credentialsStored', true)
        ->where('timeDoctor.latestImportStatus', null)
        ->whereType('timeDoctor.connectedAt', 'string'));

    expect(json_encode($response->viewData('page')['props']['timeDoctor']))
        ->not->toContain('secret-login')
        ->not->toContain('secret-password')
        ->not->toContain('secret-token');

    Http::fake([
        'td.test/api/1.0/login'     => Http::response(['data' => ['token' => 'login-token', 'expiresAt' => now()->addDay()->toIso8601String()]]),
        'td.test/api/1.0/users*'    => Http::response(['data' => []]),
        'td.test/api/1.0/projects*' => Http::response(['data' => []]),
        'td.test/api/1.0/tasks*'    => Http::response(['data' => []]),
    ]);
    $this->runTimeDoctorImport($organization, $owner);
    $organization->run(fn() => $connection->fresh()->clearCredentials());

    actingAs($owner)->get($url)->assertInertia(fn(Assert $page) => $page
        ->where('timeDoctor.credentialsStored', false)
        ->where('timeDoctor.latestImportStatus', 'finished'));
});

test('time doctor is only visible to the connected organization', function (): void {
    $ownerA = User::factory()->withOrganization()->create();
    $ownerB = User::factory()->withOrganization()->create();

    $ownerA->currentOrganization->run(fn() => TimeDoctorConnection::factory()->create());

    actingAs($ownerB)
        ->get(route('integrations.index', ['organization' => $ownerB->currentOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('timeDoctor', null));
});

test('managers, developers and custom roles holding ManageOrganization are forbidden from the jira page', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $role = $organization->run(function () {
        $role = Role::factory()->create(['name' => 'Settings Manager', 'slug' => 'settings-manager']);
        $role->rolePermissions()->create(['permission' => OrganizationPermission::ManageOrganization->value]);

        return $role;
    });

    foreach ([DefaultOrganizationRoles::MANAGER, DefaultOrganizationRoles::MEMBER, $role->slug] as $slug) {
        actingAs(activeMemberOf($organization, $slug))
            ->get(route('integrations.jira.show', ['organization' => $organization->slug]))
            ->assertForbidden();
    }
});

test('guests are redirected to login', function (string $routeName): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;

    get(route($routeName, ['organization' => $organization->slug]))
        ->assertRedirect(route('login'));
})->with('integration pages');

test('a member sees the catalog without the organization jira state', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(fn() => JiraConnection::factory()->create(['connected_by_user_id' => $owner->id]));

    actingAs(activeMemberOf($organization))
        ->get(route('integrations.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('organization-settings/integrations')
            ->where('jiraConnected', false)
            ->where('timeDoctor', null)
            ->where('googleCalendar', null));
});

test('a member is still forbidden from every jira route', function (string $method, string $routeName): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;

    actingAs(activeMemberOf($organization))
        ->{$method}(route($routeName, ['organization' => $organization->slug]), ['site' => 'devsquad.atlassian.net'])
        ->assertForbidden();
})->with([
    ['get', 'integrations.jira.show'],
    ['post', 'integrations.jira.connect'],
    ['delete', 'integrations.jira.destroy'],
]);

test('the catalog shows the signed in user their own google calendar account without tokens', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $url          = route('integrations.index', ['organization' => $organization->slug]);

    actingAs($owner)->get($url)->assertInertia(fn(Assert $page) => $page->where('googleCalendar', null));

    GoogleCalendarConnection::factory()->for($owner)->create([
        'google_email'  => 'ana@example.com',
        'access_token'  => 'secret-access',
        'refresh_token' => 'secret-refresh',
    ]);

    $response = actingAs($owner->fresh())
        ->get($url)
        ->assertInertia(fn(Assert $page) => $page->where('googleCalendar', ['email' => 'ana@example.com']));

    expect(json_encode($response->viewData('page')))->not->toContain('secret-access')
        ->not->toContain('secret-refresh');
});
