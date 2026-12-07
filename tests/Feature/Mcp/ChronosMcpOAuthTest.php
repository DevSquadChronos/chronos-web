<?php

declare(strict_types = 1);

use App\Models\McpOAuthConnection;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passport\AuthCode;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

/** @return array<string, string> */
function oauthAuthorizeQuery(string $clientId, string $redirectUri = 'https://claude.ai/api/mcp/auth_callback'): array
{
    return [
        'client_id'             => $clientId,
        'redirect_uri'          => $redirectUri,
        'response_type'         => 'code',
        'scope'                 => 'mcp:use',
        'state'                 => 'state-value',
        'code_challenge'        => rtrim(strtr(base64_encode(hash('sha256', 'verifier', true)), '+/', '-_'), '='),
        'code_challenge_method' => 'S256',
    ];
}

function registerMcpClient(string $redirectUri = 'https://claude.ai/api/mcp/auth_callback'): string
{
    return (string) postJson(route('mcp.oauth.register'), ['client_name' => 'Claude', 'redirect_uris' => [$redirectUri]])
        ->assertCreated()
        ->json('client_id');
}

test('the metadata points assistants to the chronos authorization endpoints', function (): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;

    getJson('/.well-known/oauth-authorization-server')
        ->assertOk()
        ->assertJson([
            'authorization_endpoint'           => route('passport.authorizations.authorize'),
            'token_endpoint'                   => route('passport.token'),
            'registration_endpoint'            => route('mcp.oauth.register'),
            'scopes_supported'                 => ['mcp:use'],
            'code_challenge_methods_supported' => ['S256'],
        ]);

    getJson("/.well-known/oauth-protected-resource/mcp/{$organization->slug}")
        ->assertOk()
        ->assertJson([
            'resource'              => url("/mcp/{$organization->slug}"),
            'authorization_servers' => [url('/')],
        ]);
});

test('an mcp request without a token tells the assistant where to sign in', function (): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;

    $header = mcpRequest($organization, null, 'tools/list')->assertUnauthorized()->headers->get('WWW-Authenticate');

    expect($header)->toContain('resource_metadata="' . url("/.well-known/oauth-protected-resource/mcp/{$organization->slug}") . '"');
});

test('only known assistants can register', function (string $redirectUri, int $status): void {
    postJson(route('mcp.oauth.register'), ['client_name' => 'Assistant', 'redirect_uris' => [$redirectUri]])->assertStatus($status);
})->with([
    'claude.ai'          => ['https://claude.ai/api/mcp/auth_callback', 201],
    'chatgpt.com'        => ['https://chatgpt.com/connector_platform_oauth_redirect', 201],
    'claude code'        => ['http://localhost:33418/callback', 201],
    'cursor'             => ['cursor://anysphere.cursor-retrieval/oauth/callback', 201],
    'another website'    => ['https://evil.example/callback', 400],
    'lookalike domain'   => ['https://claude.ai.evil.example/callback', 400],
    'unknown app scheme' => ['evil://callback', 400],
    'vscode.dev'         => ['https://vscode.dev/redirect', 400],
]);

test('registering has its own rate limit, apart from discovery and tokens', function (): void {
    foreach (range(1, 120) as $attempt) {
        registerMcpClient();
    }

    postJson(route('mcp.oauth.register'), ['client_name' => 'Claude', 'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']])
        ->assertTooManyRequests();

    getJson('/.well-known/oauth-authorization-server')->assertOk();
    postJson(route('passport.token'), ['grant_type' => 'refresh_token', 'client_id' => 'unknown', 'refresh_token' => 'unknown'])
        ->assertStatus(401);
});

test('the token endpoint limits each address even when the client id changes', function (): void {
    foreach (range(1, 600) as $attempt) {
        postJson(route('passport.token'), ['grant_type' => 'refresh_token', 'client_id' => "unknown-{$attempt}", 'refresh_token' => 'unknown'])
            ->assertStatus(401);
    }

    postJson(route('passport.token'), ['grant_type' => 'refresh_token', 'client_id' => 'unknown-601', 'refresh_token' => 'unknown'])
        ->assertTooManyRequests();
});

test('the token endpoint refuses a client id that is not text', function (): void {
    postJson(route('passport.token'), ['grant_type' => 'refresh_token', 'client_id' => ['unknown'], 'refresh_token' => 'unknown'])
        ->assertClientError();
});

test('the consent page names the assistant and where it sends the person back', function (): void {
    $owner    = User::factory()->withOrganization()->create();
    $clientId = registerMcpClient();

    actingAs($owner)
        ->get(route('passport.authorizations.authorize', oauthAuthorizeQuery($clientId)))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('auth/oauth-authorize')
            ->where('clientName', 'Claude')
            ->where('returnTo', 'claude.ai')
            ->where('email', $owner->email)
            ->where('error', null)
            ->whereType('authToken', 'string')
            ->whereType('csrfToken', 'string'));
});

test('the consent page says when the code goes to an app on this computer', function (string $redirectUri): void {
    $owner    = User::factory()->withOrganization()->create();
    $clientId = registerMcpClient($redirectUri);

    actingAs($owner)
        ->get(route('passport.authorizations.authorize', oauthAuthorizeQuery($clientId, $redirectUri)))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('returnTo', 'an app on this computer'));
})->with([
    'claude code' => ['http://localhost:33418/callback'],
    'cursor'      => ['cursor://anysphere.cursor-retrieval/oauth/callback'],
]);

test('the consent page names the return site when the assistant leaves the redirect out', function (): void {
    $owner = User::factory()->withOrganization()->create();
    $query = oauthAuthorizeQuery(registerMcpClient());

    unset($query['redirect_uri']);

    actingAs($owner)
        ->get(route('passport.authorizations.authorize', $query))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('returnTo', 'claude.ai'));
});

test('a guest is sent to sign in before the consent page', function (): void {
    get(route('passport.authorizations.authorize', oauthAuthorizeQuery(registerMcpClient())))->assertRedirect(route('login'));
});

test('signing in brings the person back to the consent page', function (): void {
    $owner = User::factory()->withOrganization()->create();
    $url   = route('passport.authorizations.authorize', oauthAuthorizeQuery(registerMcpClient()));

    get($url)->assertRedirect(route('login'));

    post(route('login.store'), ['email' => $owner->email, 'password' => 'password'])
        ->assertRedirect(Request::create($url)->fullUrl());
});

test('an unverified person is asked to verify their email first', function (): void {
    $owner = User::factory()->withOrganization()->unverified()->create();

    actingAs($owner)
        ->get(route('passport.authorizations.authorize', oauthAuthorizeQuery(registerMcpClient())))
        ->assertRedirect(route('verification.notice'));
});

test('coming back from sign-in loads the consent page in full', function (): void {
    $owner = User::factory()->withOrganization()->create();
    $url   = route('passport.authorizations.authorize', oauthAuthorizeQuery(registerMcpClient()));

    actingAs($owner)
        ->get($url, ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', Request::create($url)->fullUrl());
});

test('the person approves every connection, even one they approved before', function (): void {
    $owner      = User::factory()->withOrganization()->create();
    $connection = connectMcpAssistant($owner);

    actingAs($owner)
        ->get(route('passport.authorizations.authorize', oauthAuthorizeQuery($connection['clientId'])))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('auth/oauth-authorize')->whereType('authToken', 'string'));
});

test('an assistant cannot skip the consent page with prompt none, even one approved before', function (): void {
    $owner      = User::factory()->withOrganization()->create();
    $connection = connectMcpAssistant($owner);
    $codes      = AuthCode::query()->count();

    actingAs($owner)
        ->get(route('passport.authorizations.authorize', [...oauthAuthorizeQuery($connection['clientId']), 'prompt' => 'none']))
        ->assertBadRequest()
        ->assertInertia(fn(Assert $page) => $page->where('error', 'consent_required')->where('authToken', null));

    expect(AuthCode::query()->count())->toBe($codes);
});

test('an assistant whose client no longer exists is asked to be added again', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(route('passport.authorizations.authorize', oauthAuthorizeQuery((string) Str::uuid())))
        ->assertBadRequest()
        ->assertInertia(fn(Assert $page) => $page->where('error', 'unknown_client')->where('authToken', null));
});

test('an assistant cannot sign the person out of chronos', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(route('passport.authorizations.authorize', [...oauthAuthorizeQuery(registerMcpClient()), 'prompt' => 'login']))
        ->assertOk();

    assertAuthenticatedAs($owner);
});

test('a code challenge other than S256 is refused', function (?string $method): void {
    $owner = User::factory()->withOrganization()->create();
    $query = [...oauthAuthorizeQuery(registerMcpClient()), 'code_challenge' => str_repeat('p', 50), 'code_challenge_method' => $method];

    actingAs($owner)
        ->get(route('passport.authorizations.authorize', array_filter($query)))
        ->assertBadRequest()
        ->assertInertia(fn(Assert $page) => $page->where('error', 'invalid_request')->where('authToken', null));
})->with(['plain' => ['plain'], 'missing' => [null]]);

test('a redirect the assistant did not register is refused without sending the person anywhere', function (string $redirectUri): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(route('passport.authorizations.authorize', oauthAuthorizeQuery(registerMcpClient(), $redirectUri)))
        ->assertBadRequest()
        ->assertInertia(fn(Assert $page) => $page->component('auth/oauth-authorize')->where('error', 'invalid_request'))
        ->assertSessionMissing('authToken');
})->with([
    'another website'      => ['https://evil.example/callback'],
    'another allowed site' => ['https://chatgpt.com/connector_platform_oauth_redirect'],
]);

test('cancelling sends the person back to the assistant with no access', function (): void {
    $owner     = User::factory()->withOrganization()->create();
    $authToken = actingAs($owner)
        ->get(route('passport.authorizations.authorize', oauthAuthorizeQuery(registerMcpClient())))
        ->inertiaProps('authToken');

    $location = (string) actingAs($owner)
        ->post(route('passport.authorizations.deny') . '?_method=DELETE', ['auth_token' => $authToken])
        ->assertRedirect()
        ->headers->get('Location');

    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    expect($location)->toStartWith('https://claude.ai/api/mcp/auth_callback?')
        ->and($query)->toMatchArray(['error' => 'access_denied', 'state' => 'state-value'])
        ->and(Token::query()->count())->toBe(0)
        ->and(AuthCode::query()->count())->toBe(0);
});

test('an old or already used consent page shows a message instead of an error', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->post(route('passport.authorizations.approve'), ['auth_token' => 'already-used'])
        ->assertForbidden()
        ->assertInertia(fn(Assert $page) => $page->component('auth/oauth-authorize')->where('error', 'expired'));
});

test('an impersonation session cannot connect an assistant', function (): void {
    $owner    = User::factory()->withOrganization()->create();
    $member   = activeMemberOf($owner->currentOrganization);
    $clientId = registerMcpClient();

    actingAs($member)
        ->withSession(['impersonate' => $member->id])
        ->get(route('passport.authorizations.authorize', oauthAuthorizeQuery($clientId)))
        ->assertForbidden()
        ->assertInertia(fn(Assert $page) => $page
            ->component('auth/oauth-authorize')
            ->where('error', 'impersonating')
            ->where('authToken', null));

    actingAs($member)
        ->withSession(['impersonate' => $member->id])
        ->post(route('passport.authorizations.approve'), ['auth_token' => 'anything'])
        ->assertForbidden()
        ->assertInertia(fn(Assert $page) => $page->where('error', 'impersonating'));

    actingAs($member)
        ->withSession(['impersonate' => $member->id])
        ->delete(route('passport.authorizations.deny'), ['auth_token' => 'anything'])
        ->assertForbidden()
        ->assertInertia(fn(Assert $page) => $page->where('error', 'impersonating'));
});

test('a connected assistant reads chronos through mcp', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    $tools = mcpRequest($organization, connectMcpAssistant($member)['accessToken'], 'tools/list')
        ->assertOk()
        ->json('result.tools');

    expect(array_column($tools, 'name'))->toContain('list-projects', 'tracked-time-report', 'start-timer', 'pause-timer', 'edit-time-entry');
});

test('a connection works only in the first organization it reaches, even after refreshing', function (): void {
    $owner              = User::factory()->withOrganization()->create();
    $firstOrganization  = $owner->currentOrganization;
    $secondOrganization = User::factory()->withOrganization()->create()->currentOrganization;
    $strangerOrg        = User::factory()->withOrganization()->create()->currentOrganization;

    $secondOrganization->users()->attach($owner, ['role_id' => $secondOrganization->roleIdFor('member')]);

    $connection = connectMcpAssistant($owner);

    mcpRequest($firstOrganization, $connection['accessToken'], 'tools/list')->assertOk();
    mcpRequest($secondOrganization, $connection['accessToken'], 'tools/list')
        ->assertForbidden()
        ->assertJsonPath('message', 'This token cannot access this Chronos organization through MCP.');
    mcpRequest($strangerOrg, $connection['accessToken'], 'tools/list')->assertNotFound();

    $refreshedToken = (string) postJson(route('passport.token'), [
        'grant_type'    => 'refresh_token',
        'client_id'     => $connection['clientId'],
        'refresh_token' => $connection['refreshToken'],
    ])->assertOk()->json('access_token');

    mcpRequest($firstOrganization, $refreshedToken, 'tools/list')->assertOk();
    mcpRequest($secondOrganization, $refreshedToken, 'tools/list')->assertForbidden();
});

test('each assistant picks its own organization', function (): void {
    $owner              = User::factory()->withOrganization()->create();
    $firstOrganization  = $owner->currentOrganization;
    $secondOrganization = User::factory()->withOrganization()->create()->currentOrganization;

    $secondOrganization->users()->attach($owner, ['role_id' => $secondOrganization->roleIdFor('member')]);

    mcpRequest($firstOrganization, connectMcpAssistant($owner)['accessToken'], 'tools/list')->assertOk();
    mcpRequest($secondOrganization, connectMcpAssistant($owner)['accessToken'], 'tools/list')->assertOk();
});

test('a deactivated member loses the connection, and reactivating them does not bring it back', function (): void {
    $owner             = User::factory()->withOrganization()->create();
    $organization      = $owner->currentOrganization;
    $member            = User::factory()->withOrganization()->create();
    $otherOrganization = $member->currentOrganization;
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $accessToken      = connectMcpAssistant($member)['accessToken'];
    $otherAccessToken = connectMcpAssistant($member, 'ChatGPT')['accessToken'];

    mcpRequest($organization, $accessToken, 'tools/list')->assertOk();
    mcpRequest($otherOrganization, $otherAccessToken, 'tools/list')->assertOk();

    actingAs($owner)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->post(route('members.reactivate', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertSessionHasNoErrors();

    app('auth')->forgetGuards();

    mcpRequest($organization, $accessToken, 'tools/list')->assertUnauthorized();
    mcpRequest($otherOrganization, $otherAccessToken, 'tools/list')->assertOk();

    expect(McpOAuthConnection::query()->whereBelongsTo($member)->pluck('organization_id')->all())->toBe([$otherOrganization->id]);
});

test('an oauth token without the mcp scope is refused', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    Passport::actingAs($owner, [], 'api');

    postJson(route('mcp.chronos', ['organization' => $organization->slug]), ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
        ->assertForbidden()
        ->assertJsonPath('message', 'This token cannot access this Chronos organization through MCP.');
});

test('an organization that requires two-factor refuses connections of people without it', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->forceFill(['two_factor_required_at' => now()])->save();

    mcpRequest($organization, connectMcpAssistant($owner)['accessToken'], 'tools/list')
        ->assertForbidden()
        ->assertJsonPath('message', 'This Chronos organization requires two-factor authentication. Turn it on in your Chronos account to use MCP.');

    expect(McpOAuthConnection::query()->exists())->toBeFalse();
});

test('an organization that requires two-factor accepts connections of people with it', function (): void {
    $owner        = User::factory()->withTwoFactor()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->forceFill(['two_factor_required_at' => now()])->save();

    mcpRequest($organization, connectMcpAssistant($owner)['accessToken'], 'tools/list')->assertOk();
});

test('an oauth token cannot call the desktop api or broadcasting', function (): void {
    $owner   = User::factory()->withOrganization()->create();
    $headers = ['Authorization' => 'Bearer ' . connectMcpAssistant($owner)['accessToken']];

    getJson(route('api.auth.me'), tokenHeaderFor($owner))->assertOk();

    app('auth')->forgetGuards();
    getJson(route('api.auth.me'), $headers)->assertUnauthorized();

    app('auth')->forgetGuards();
    postJson('/api/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => "private-users.{$owner->id}"], $headers)
        ->assertUnauthorized();
});

test('the assistant stays connected by refreshing its token', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $connection   = connectMcpAssistant($owner);
    $refresh      = fn(): Illuminate\Testing\TestResponse => postJson(route('passport.token'), [
        'grant_type'    => 'refresh_token',
        'client_id'     => $connection['clientId'],
        'refresh_token' => $connection['refreshToken'],
    ]);

    $accessToken = (string) $refresh()->assertOk()->json('access_token');

    mcpRequest($organization, $accessToken, 'tools/list')->assertOk();
    mcpRequest($organization, $connection['accessToken'], 'tools/list')->assertUnauthorized();

    $refresh()->assertBadRequest();
});
