<?php

declare(strict_types = 1);

use App\Models\McpOAuthConnection;
use App\Models\Organization;
use App\Models\User;
use App\Support\McpToken;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passport\Client;
use Laravel\Passport\Database\Factories\ClientFactory;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;
use Laravel\Sanctum\PersonalAccessToken;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

function mcpIntegrationRoute(string $action, Organization $organization): string
{
    return route("integrations.mcp.{$action}", ['organization' => $organization->slug]);
}

function mcpTokensOf(User $user): int
{
    return $user->tokens()->where('name', McpToken::NAME)->count();
}

test('a member creates an mcp token and sees it once', function (): void {
    $this->freezeTime();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    actingAs($member)
        ->from(route('integrations.mcp.show', ['organization' => $organization->slug]))
        ->post(mcpIntegrationRoute('store', $organization))
        ->assertRedirect(route('integrations.mcp.show', ['organization' => $organization->slug]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Token created']);

    $plainToken = session()->get(SessionKey::FLASH_DATA, [])['mcpToken'] ?? null;
    $token      = PersonalAccessToken::findToken((string) $plainToken);

    expect($token?->tokenable_id)->toBe($member->id)
        ->and($token?->abilities)->toBe([McpToken::abilityFor($organization)])
        ->and($token?->expires_at?->toDateTimeString())->toBe(now()->addDays(McpToken::LIFETIME_DAYS)->toDateTimeString());

    actingAs($member)
        ->get(route('integrations.mcp.show', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('mcp.url', route('mcp.chronos', ['organization' => $organization->slug]))
            ->whereNot('mcp.token', null)
            ->where('mcp.token.lastUsedAt', null));
});

test('creating a new token replaces the previous one', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $oldToken     = mcpTokenFor($owner, $organization);

    actingAs($owner)->post(mcpIntegrationRoute('store', $organization))->assertRedirect();

    expect(mcpTokensOf($owner))->toBe(1)
        ->and(PersonalAccessToken::findToken($oldToken))->toBeNull();
});

test('revoking removes only the mcp token for this organization', function (): void {
    $owner             = User::factory()->withOrganization()->create();
    $organization      = $owner->currentOrganization;
    $otherOrganization = User::factory()->withOrganization()->create()->currentOrganization;
    $desktopToken      = $owner->createToken('chronos-app')->plainTextToken;

    $otherOrganization->users()->attach($owner, ['role_id' => $otherOrganization->roleIdFor('member')]);

    mcpTokenFor($owner, $organization);
    $otherOrganizationToken = mcpTokenFor($owner, $otherOrganization);

    actingAs($owner)
        ->delete(mcpIntegrationRoute('destroy', $organization))
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Token revoked']);

    expect(mcpTokensOf($owner))->toBe(1)
        ->and(PersonalAccessToken::findToken($otherOrganizationToken))->not->toBeNull()
        ->and(PersonalAccessToken::findToken($desktopToken))->not->toBeNull();

    actingAs($owner)
        ->get(route('integrations.mcp.show', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('mcp.token', null));
});

test('a member opens the ai assistants page with their token and connections', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    mcpTokenFor($member, $organization);

    actingAs($member)
        ->get(mcpIntegrationRoute('show', $organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('organization-settings/mcp-integration')
            ->where('mcp.url', route('mcp.chronos', ['organization' => $organization->slug]))
            ->where('mcp.canManage', true)
            ->whereNot('mcp.token', null)
            ->where('mcp.connections', []));
});

test('guests are redirected to login', function (string $method, string $action): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;

    $this->{$method}(mcpIntegrationRoute($action, $organization))->assertRedirect(route('login'));
})->with([
    'show'    => ['get', 'show'],
    'store'   => ['post', 'store'],
    'destroy' => ['delete', 'destroy'],
]);

test('guests are redirected to login when disconnecting an assistant', function (): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;

    $this->delete(mcpConnectionRoute($organization, (string) Str::uuid()))->assertRedirect(route('login'));
});

test('an impersonation session cannot create or revoke an mcp token', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $existing     = mcpTokenFor($member, $organization);

    actingAs($member)->withSession(['impersonate' => $member->id])->post(mcpIntegrationRoute('store', $organization))->assertForbidden();
    actingAs($member)->withSession(['impersonate' => $member->id])->delete(mcpIntegrationRoute('destroy', $organization))->assertForbidden();

    expect(mcpTokensOf($member))->toBe(1)
        ->and(PersonalAccessToken::findToken($existing))->not->toBeNull();

    actingAs($member)
        ->withSession(['impersonate' => $member->id])
        ->get(route('integrations.mcp.show', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('mcp.canManage', false));
});

test('an expired token is shown as no token and the card shows when it expires', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    mcpTokenFor($owner, $organization);

    $expiresAt = $owner->tokens()->sole()->created_at?->addMinutes((int) config('sanctum.expiration'))->toIso8601ZuluString('millisecond');

    actingAs($owner)
        ->get(route('integrations.mcp.show', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('mcp.canManage', true)
            ->where('mcp.token.expiresAt', $expiresAt));

    $this->travel((int) config('sanctum.expiration') + 1)->minutes();

    actingAs($owner)
        ->get(route('integrations.mcp.show', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('mcp.token', null));
});

test('the card hides a token as soon as the sanctum guard would refuse it', function (): void {
    $this->freezeSecond();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    mcpTokenFor($owner, $organization);
    $owner->tokens()->sole()->forceFill(['expires_at' => now()->addDay()])->save();

    actingAs($owner)
        ->get(route('integrations.mcp.show', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('mcp.token.expiresAt', now()->addDay()->startOfSecond()->toIso8601ZuluString('millisecond')));

    $this->travel(1)->day();

    actingAs($owner)
        ->get(route('integrations.mcp.show', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('mcp.token', null));
});

function mcpConnectionRoute(Organization $organization, string $clientId): string
{
    return route('integrations.mcp.connections.destroy', ['organization' => $organization->slug, 'client' => $clientId]);
}

function oauthTokenFor(User $user, Client $client, CarbonInterface $expiresAt, bool $revoked = false, ?CarbonInterface $refreshExpiresAt = null, bool $refreshRevoked = false): Token
{
    $token = Token::query()->forceCreate([
        'id'         => Str::random(80),
        'user_id'    => $user->id,
        'client_id'  => $client->getKey(),
        'scopes'     => ['mcp:use'],
        'revoked'    => $revoked,
        'expires_at' => $expiresAt,
    ]);

    if ($refreshExpiresAt !== null) {
        RefreshToken::query()->forceCreate([
            'id'              => Str::random(80),
            'access_token_id' => $token->getKey(),
            'revoked'         => $refreshRevoked,
            'expires_at'      => $refreshExpiresAt,
        ]);
    }

    return $token;
}

test('the card lists a connection while it can still refresh, and hides it once it cannot', function (bool $listed, Closure $tokens): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $client       = ClientFactory::new()->asPublic()->create(['name' => 'Claude']);

    $tokens($owner, $client);

    actingAs($owner)
        ->get(route('integrations.mcp.show', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->has('mcp.connections', $listed ? 1 : 0));
})->with([
    'access token still valid'            => [true, fn(User $user, Client $client) => oauthTokenFor($user, $client, now()->addHour())],
    'access token expired, refresh valid' => [true, fn(User $user, Client $client) => oauthTokenFor($user, $client, now()->subHour(), refreshExpiresAt: now()->addDays(29))],
    'refreshed, old token revoked'        => [true, function (User $user, Client $client): void {
        oauthTokenFor($user, $client, now()->subHour(), revoked: true, refreshExpiresAt: now()->addDays(29), refreshRevoked: true);
        oauthTokenFor($user, $client, now()->addHour(), refreshExpiresAt: now()->addDays(30));
    }],
    'access and refresh expired'      => [false, fn(User $user, Client $client) => oauthTokenFor($user, $client, now()->subDays(31), refreshExpiresAt: now()->subDay())],
    'access expired, refresh revoked' => [false, fn(User $user, Client $client) => oauthTokenFor($user, $client, now()->subHour(), refreshExpiresAt: now()->addDays(29), refreshRevoked: true)],
    'access token revoked'            => [false, fn(User $user, Client $client) => oauthTokenFor($user, $client, now()->addHour(), revoked: true)],
    'client revoked'                  => [false, function (User $user, Client $client): void {
        $client->forceFill(['revoked' => true])->save();
        oauthTokenFor($user, $client, now()->addHour());
    }],
]);

test('the card shows when each assistant connected and was last active, by name', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $this->travelTo('2026-11-01 09:00:00');
    $cursor = ClientFactory::new()->asPublic()->create(['name' => 'Cursor']);
    $claude = ClientFactory::new()->asPublic()->create(['name' => 'Claude']);
    oauthTokenFor($owner, $claude, now()->subMinute(), revoked: true);

    $this->travelTo('2026-11-03 15:30:00');
    oauthTokenFor($owner, $claude, now()->addHour());
    oauthTokenFor($owner, $cursor, now()->addHour());

    actingAs($owner)
        ->get(route('integrations.mcp.show', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('mcp.connections.0.name', 'Claude')
            ->where('mcp.connections.0.connectedAt', '2026-11-01T09:00:00.000Z')
            ->where('mcp.connections.0.lastUsedAt', '2026-11-03T15:30:00.000Z')
            ->where('mcp.connections.1.name', 'Cursor'));
});

test('the card lists an assistant everywhere until it reaches an organization, then only there', function (): void {
    $owner             = User::factory()->withOrganization()->create();
    $organization      = $owner->currentOrganization;
    $otherOrganization = User::factory()->withOrganization()->create()->currentOrganization;

    $otherOrganization->users()->attach($owner, ['role_id' => $otherOrganization->roleIdFor('member')]);

    $connection = connectMcpAssistant($owner, 'Claude');
    $listed     = fn(Organization $listedIn): int => count(actingAs($owner)
        ->get(route('integrations.mcp.show', ['organization' => $listedIn->slug]))
        ->inertiaProps('mcp.connections'));

    expect($listed($organization))->toBe(1)
        ->and($listed($otherOrganization))->toBe(1);

    mcpRequest($organization, $connection['accessToken'], 'tools/list')->assertOk();

    actingAs($owner)
        ->get(route('integrations.mcp.show', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->has('mcp.connections', 1)
            ->where('mcp.connections.0.id', $connection['clientId'])
            ->where('mcp.connections.0.name', 'Claude')
            ->whereType('mcp.connections.0.connectedAt', 'string')
            ->whereType('mcp.connections.0.lastUsedAt', 'string'));

    expect($listed($otherOrganization))->toBe(0);
});

test('an assistant tied to an organization the person left is listed everywhere so it can be disconnected', function (): void {
    $owner             = User::factory()->withOrganization()->create();
    $organization      = $owner->currentOrganization;
    $otherOrganization = User::factory()->withOrganization()->create()->currentOrganization;

    $otherOrganization->users()->attach($owner, ['role_id' => $otherOrganization->roleIdFor('member')]);

    $connection = connectMcpAssistant($owner, 'Claude');

    mcpRequest($otherOrganization, $connection['accessToken'], 'tools/list')->assertOk();

    $otherOrganization->users()->updateExistingPivot($owner->id, ['deactivated_at' => now()]);

    actingAs($owner)
        ->get(route('integrations.mcp.show', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->has('mcp.connections', 1)
            ->where('mcp.connections.0.id', $connection['clientId']));

    actingAs($owner)
        ->delete(mcpConnectionRoute($organization, $connection['clientId']))
        ->assertRedirect();

    expect(McpOAuthConnection::query()->whereBelongsTo($owner)->exists())->toBeFalse();
});

test("another person's connection to another organization does not hide the assistant", function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $client       = ClientFactory::new()->asPublic()->create(['name' => 'Claude']);

    oauthTokenFor($owner, $client, now()->addHour());
    McpOAuthConnection::factory()->create(['client_id' => $client->getKey()]);

    actingAs($owner)
        ->get(route('integrations.mcp.show', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->has('mcp.connections', 1));
});

test('the disconnect message keeps the name the assistant registered as plain text', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $client       = ClientFactory::new()->asPublic()->create(['name' => '<b>Claude</b>']);

    oauthTokenFor($owner, $client, now()->addHour());

    actingAs($owner)
        ->delete(mcpConnectionRoute($organization, (string) $client->getKey()))
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => '<b>Claude</b> disconnected']);
});

test('disconnecting an assistant ends its access and its refresh token', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $connection   = connectMcpAssistant($owner);
    $client       = Client::query()->findOrFail($connection['clientId']);
    $otherToken   = oauthTokenFor(activeMemberOf($organization), $client, now()->addHour());

    mcpRequest($organization, $connection['accessToken'], 'tools/list')->assertOk();

    actingAs($owner)
        ->delete(mcpConnectionRoute($organization, $connection['clientId']))
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => "{$client->name} disconnected"]);

    mcpRequest($organization, $connection['accessToken'], 'tools/list')->assertUnauthorized();

    postJson(route('passport.token'), [
        'grant_type'    => 'refresh_token',
        'client_id'     => $connection['clientId'],
        'refresh_token' => $connection['refreshToken'],
    ])->assertBadRequest();

    expect(Token::query()->whereKey($otherToken->getKey())->exists())->toBeTrue()
        ->and(McpOAuthConnection::query()->whereBelongsTo($owner)->exists())->toBeFalse();

    actingAs($owner)
        ->get(route('integrations.mcp.show', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->has('mcp.connections', 0));
});

test('disconnecting an assistant the person never connected is not found', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)->delete(mcpConnectionRoute($owner->currentOrganization, (string) Str::uuid()))->assertNotFound();
});

test("a person cannot disconnect someone else's assistant", function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $connection   = connectMcpAssistant($member);

    actingAs($owner)->delete(mcpConnectionRoute($organization, $connection['clientId']))->assertNotFound();

    mcpRequest($organization, $connection['accessToken'], 'tools/list')->assertOk();
});

test('an impersonation session cannot disconnect an assistant', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $connection   = connectMcpAssistant($member);

    actingAs($member)
        ->withSession(['impersonate' => $member->id])
        ->delete(mcpConnectionRoute($organization, $connection['clientId']))
        ->assertForbidden();

    mcpRequest($organization, $connection['accessToken'], 'tools/list')->assertOk();
});

test('ai assistants count as connected only where they work', function (string $setup, bool $connected, bool $connectedBySignIn): void {
    $owner             = User::factory()->withOrganization()->create();
    $organization      = $owner->currentOrganization;
    $otherOrganization = User::factory()->withOrganization()->create()->currentOrganization;
    $client            = ClientFactory::new()->asPublic()->create(['name' => 'Claude']);

    $otherOrganization->users()->attach($owner, ['role_id' => $otherOrganization->roleIdFor('member')]);

    match ($setup) {
        'token'      => mcpTokenFor($owner, $organization),
        'used here'  => McpOAuthConnection::factory()->create(['user_id' => $owner->id, 'client_id' => $client->getKey(), 'organization_id' => $organization->id]),
        'used there' => McpOAuthConnection::factory()->create(['user_id' => $owner->id, 'client_id' => $client->getKey(), 'organization_id' => $otherOrganization->id]),
        default      => null,
    };

    if ($setup !== 'token' && $setup !== 'nothing') {
        oauthTokenFor($owner, $client, now()->addHour());
    }

    actingAs($owner)
        ->get(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('mcpConnected', $connected)
            ->missing('mcp'));

    actingAs($owner)
        ->get(mcpIntegrationRoute('show', $organization))
        ->assertInertia(fn(Assert $page) => $page
            ->where('mcp.connected', $connected)
            ->where('mcp.connectedBySignIn', $connectedBySignIn));
})->with([
    'a token for this organization'                      => ['token', true, false],
    'a connection that already works here'               => ['used here', true, true],
    'a connection that has not reached any organization' => ['not used yet', false, false],
    'a connection that works in another organization'    => ['used there', false, false],
    'nothing'                                            => ['nothing', false, false],
]);

test('the page tells how many days a personal token lasts', function (int | string | null $sanctumMinutes, int $days): void {
    config(['sanctum.expiration' => $sanctumMinutes]);

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->get(mcpIntegrationRoute('show', $organization))
        ->assertInertia(fn(Assert $page) => $page->where('mcp.tokenLifetimeDays', $days));
})->with([
    'no sanctum limit'          => [null, McpToken::LIFETIME_DAYS],
    'sanctum allows longer'     => [60 * 24 * 90, McpToken::LIFETIME_DAYS],
    'sanctum cuts it to a week' => [60 * 24 * 7, 7],
]);
