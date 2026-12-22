<?php

declare(strict_types = 1);

use App\Enums\JiraSyncStatus;
use App\Jobs\SyncJiraProjectsJob;
use App\Models\JiraConnection;
use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    Http::preventStrayRequests();

    config()->set('services.atlassian', [
        'client_id'     => 'client-id',
        'client_secret' => 'client-secret',
        'redirect'      => 'https://chronos.test/integrations/jira/callback',
    ]);
});

/** @return array{state: string, organization: string, user_id: int, site: string} */
function jiraOAuthSession(Organization $organization, User $user, string $site = 'devsquad.atlassian.net'): array
{
    return ['state' => 'expected-state', 'organization' => $organization->slug, 'user_id' => $user->id, 'site' => $site];
}

function fakeAtlassianConnect(string $matchingSite = 'https://devsquad.atlassian.net'): void
{
    Http::fake([
        'auth.atlassian.com/oauth/token' => Http::response([
            'access_token'  => 'new-access',
            'refresh_token' => 'new-refresh',
            'expires_in'    => 3600,
            'scope'         => 'read:jira-work offline_access',
        ]),
        'api.atlassian.com/oauth/token/accessible-resources' => Http::response([
            ['id' => 'other-cloud', 'url' => 'https://other.atlassian.net', 'name' => 'other', 'scopes' => [], 'avatarUrl' => ''],
            ['id' => 'devsquad-cloud', 'url' => $matchingSite, 'name' => 'devsquad', 'scopes' => [], 'avatarUrl' => ''],
        ]),
    ]);
}

test('the site is required and must be a full jira address', function (string $site, string $message): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('integrations.jira.connect', ['organization' => $organization->slug]), ['site' => $site])
        ->assertSessionHasErrors(['site' => $message])
        ->assertSessionMissing('jira_oauth');
})->with([
    'empty'        => ['', 'Enter your Jira site.'],
    'partial name' => ['devsquad', 'Use the full address, like yourcompany.atlassian.net.'],
]);

test('a valid site starts the atlassian sign in', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $response = actingAs($owner)
        ->withHeaders(['X-Inertia' => 'true'])
        ->post(route('integrations.jira.connect', ['organization' => $organization->slug]), ['site' => 'https://DevSquad.atlassian.net/'])
        ->assertStatus(409);

    $oauth    = session('jira_oauth');
    $location = (string) $response->headers->get('X-Inertia-Location');

    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    expect($oauth['site'])->toBe('devsquad.atlassian.net')
        ->and($oauth['organization'])->toBe($organization->slug)
        ->and($oauth['user_id'])->toBe($owner->id)
        ->and($location)->toStartWith('https://auth.atlassian.com/authorize?')
        ->and($query)->toMatchArray([
            'audience'      => 'api.atlassian.com',
            'client_id'     => 'client-id',
            'scope'         => 'read:jira-work offline_access',
            'redirect_uri'  => 'https://chronos.test/integrations/jira/callback',
            'state'         => $oauth['state'],
            'response_type' => 'code',
            'prompt'        => 'consent',
        ]);
});

test('connect is refused when jira is already connected', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(fn() => JiraConnection::factory()->create(['connected_by_user_id' => $owner->id]));

    actingAs($owner)
        ->post(route('integrations.jira.connect', ['organization' => $organization->slug]), ['site' => 'devsquad.atlassian.net'])
        ->assertSessionHasErrors(['site' => 'Jira is already connected.']);
});

test('managers and developers cannot connect jira', function (string $role): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;

    actingAs(activeMemberOf($organization, $role))
        ->post(route('integrations.jira.connect', ['organization' => $organization->slug]), ['site' => 'devsquad.atlassian.net'])
        ->assertForbidden();
})->with([DefaultOrganizationRoles::MANAGER, DefaultOrganizationRoles::MEMBER]);

test('the central callback forwards only the oauth params to the organization callback', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->withSession(['jira_oauth' => jiraOAuthSession($organization, $owner)])
        ->get(route('integrations.jira.oauth.callback', ['code' => 'the-code', 'state' => 'expected-state', 'foo' => 'bar']))
        ->assertRedirect(route('integrations.jira.callback', [
            'organization' => $organization->slug,
            'code'         => 'the-code',
            'state'        => 'expected-state',
        ]));
});

test('the central callback without a pending connect goes home with an error', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(route('integrations.jira.oauth.callback', ['code' => 'the-code', 'state' => 'x']))
        ->assertRedirect(route('home'))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Jira was not connected. Please try again.']);
});

test('the callback saves the connection and starts the first sync', function (): void {
    Queue::fake();
    fakeAtlassianConnect();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->withSession(['jira_oauth' => jiraOAuthSession($organization, $owner)])
        ->get(route('integrations.jira.callback', ['organization' => $organization->slug, 'code' => 'the-code', 'state' => 'expected-state']))
        ->assertRedirect(route('integrations.jira.show', ['organization' => $organization->slug]))
        ->assertSessionMissing('jira_oauth');

    $organization->run(function () use ($owner): void {
        $connection = JiraConnection::query()->sole();

        expect($connection->site)->toBe('devsquad.atlassian.net')
            ->and($connection->cloud_id)->toBe('devsquad-cloud')
            ->and($connection->connected_by_user_id)->toBe($owner->id)
            ->and($connection->access_token)->toBe('new-access')
            ->and($connection->refresh_token)->toBe('new-refresh')
            ->and($connection->token_expires_at->isFuture())->toBeTrue()
            ->and($connection->sync_status)->toBe(JiraSyncStatus::Running);
    });

    Queue::assertPushed(SyncJiraProjectsJob::class, 1);

    Http::assertSent(fn($request) => $request->url() === 'https://auth.atlassian.com/oauth/token'
        && $request['grant_type'] === 'authorization_code'
        && $request['code'] === 'the-code'
        && $request['client_secret'] === 'client-secret'
        && $request['redirect_uri'] === 'https://chronos.test/integrations/jira/callback');
});

test('a declined consent leaves jira not connected', function (): void {
    Queue::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->withSession(['jira_oauth' => jiraOAuthSession($organization, $owner)])
        ->get(route('integrations.jira.callback', ['organization' => $organization->slug, 'error' => 'access_denied', 'state' => 'expected-state']))
        ->assertRedirect(route('integrations.jira.show', ['organization' => $organization->slug]))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Jira was not connected.']);

    expect($organization->run(fn() => JiraConnection::query()->exists()))->toBeFalse();
    Queue::assertNotPushed(SyncJiraProjectsJob::class);
});

test('a callback that does not match the pending connect is refused', function (Closure $session): void {
    Queue::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $other        = User::factory()->withOrganization()->create()->currentOrganization;

    actingAs($owner)
        ->withSession(['jira_oauth' => $session($organization, $owner, $other)])
        ->get(route('integrations.jira.callback', ['organization' => $organization->slug, 'code' => 'the-code', 'state' => 'expected-state']))
        ->assertRedirect(route('integrations.jira.show', ['organization' => $organization->slug]))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Jira was not connected. Please try again.']);

    expect($organization->run(fn() => JiraConnection::query()->exists()))->toBeFalse();
})->with([
    'wrong state'        => fn() => fn(Organization $organization, User $owner) => ['state' => 'other-state'] + jiraOAuthSession($organization, $owner),
    'missing session'    => fn() => fn() => null,
    'other organization' => fn() => fn(Organization $organization, User $owner, Organization $other) => jiraOAuthSession($other, $owner),
    'other user'         => fn() => fn(Organization $organization, User $owner) => ['user_id' => $owner->id + 1000] + jiraOAuthSession($organization, $owner),
]);

test('an account that cannot open the site leaves jira not connected', function (): void {
    Queue::fake();
    fakeAtlassianConnect('https://elsewhere.atlassian.net');

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->withSession(['jira_oauth' => jiraOAuthSession($organization, $owner)])
        ->get(route('integrations.jira.callback', ['organization' => $organization->slug, 'code' => 'the-code', 'state' => 'expected-state']))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => "The Atlassian account you signed in with can't open devsquad.atlassian.net."]);

    expect($organization->run(fn() => JiraConnection::query()->exists()))->toBeFalse();
});

test('a rejected code exchange leaves jira not connected', function (): void {
    Queue::fake();
    Http::fake(['auth.atlassian.com/oauth/token' => Http::response(['error' => 'invalid_grant'], 400)]);

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->withSession(['jira_oauth' => jiraOAuthSession($organization, $owner)])
        ->get(route('integrations.jira.callback', ['organization' => $organization->slug, 'code' => 'the-code', 'state' => 'expected-state']))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Jira was not connected. Please try again.']);

    expect($organization->run(fn() => JiraConnection::query()->exists()))->toBeFalse();
});

test('a connection made meanwhile keeps the workspace at one connection', function (): void {
    Queue::fake();
    fakeAtlassianConnect();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(fn() => JiraConnection::factory()->create(['connected_by_user_id' => $owner->id]));

    actingAs($owner)
        ->withSession(['jira_oauth' => jiraOAuthSession($organization, $owner)])
        ->get(route('integrations.jira.callback', ['organization' => $organization->slug, 'code' => 'the-code', 'state' => 'expected-state']))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Jira is already connected.']);

    expect($organization->run(fn() => JiraConnection::query()->count()))->toBe(1);
    Queue::assertNotPushed(SyncJiraProjectsJob::class);
});

test('a manager cannot complete the callback', function (): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);

    actingAs($manager)
        ->withSession(['jira_oauth' => jiraOAuthSession($organization, $manager)])
        ->get(route('integrations.jira.callback', ['organization' => $organization->slug, 'code' => 'the-code', 'state' => 'expected-state']))
        ->assertForbidden();
});

test('a connection made by someone else during the callback is kept', function (): void {
    Queue::fake();
    fakeAtlassianConnect();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    JiraConnection::creating(function (JiraConnection $connection): void {
        if ($connection->site === 'devsquad.atlassian.net') {
            JiraConnection::factory()->create(['site' => 'first.atlassian.net']);
        }
    });

    actingAs($owner)
        ->withSession(['jira_oauth' => jiraOAuthSession($organization, $owner)])
        ->get(route('integrations.jira.callback', ['organization' => $organization->slug, 'code' => 'the-code', 'state' => 'expected-state']))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Jira is already connected.']);

    expect($organization->run(fn() => JiraConnection::query()->pluck('site')->all()))->toBe(['first.atlassian.net']);
});
