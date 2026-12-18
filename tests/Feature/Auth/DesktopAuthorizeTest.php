<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\OrganizationAllowedDomain;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;

/**
 * A fresh PKCE pair. The verifier never leaves the client; only the S256
 * challenge is sent to the authorize endpoint.
 *
 * @return array{0: string, 1: string}
 */
function pkcePair(): array
{
    $verifier = Str::random(64);

    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

    return [$verifier, $challenge];
}

/**
 * Keys are sorted because Symfony normalizes the query string when it stores
 * the intended URL, so an unsorted `route()` string would never match the
 * redirect target the login round-trip produces.
 *
 * @param array<string, string> $overrides
 */
function authorizeUrl(array $overrides = []): string
{
    [, $challenge] = pkcePair();

    $query = [
        'state'                 => 'client-state-abc',
        'code_challenge'        => $challenge,
        'code_challenge_method' => 'S256',
        'redirect_uri'          => config('services.chronos_app.callback_uri'),
        ...$overrides,
    ];

    ksort($query);

    return route('auth.desktop.authorize', $query);
}

function issuedCodeEntry(string $code): ?array
{
    return Cache::get('desktop-auth-code:' . hash('sha256', $code));
}

/** Pulls the `code` back out of the deep link the page hands to the desktop app. */
function codeFromCallbackUrl(string $callbackUrl): string
{
    expect(Str::before($callbackUrl, '?'))->toBe(config('services.chronos_app.callback_uri'));

    parse_str((string) parse_url($callbackUrl, PHP_URL_QUERY), $query);

    return $query['code'];
}

test('an authenticated verified member is handed a code and the callback deep link', function (): void {
    $user = User::factory()->create(['email' => 'member@example.com']);

    $response = $this->actingAs($user)->get(authorizeUrl());

    $response->assertOk();

    $response->assertInertia(
        fn(Assert $page) => $page
            ->component('auth/desktop-authorized')
            ->where('email', 'member@example.com')
            ->where('error', null)
            ->where('callbackUrl', fn(string $url): bool => str_starts_with($url, 'chronos-app://auth/callback?code=')),
    );
});

test('the page names the signed-in email and the deep link carries the state back', function (): void {
    $user = User::factory()->create(['email' => 'member@example.com']);

    $response = $this->actingAs($user)->get(authorizeUrl(['state' => 'state-to-echo']));

    $callbackUrl = $response->viewData('page')['props']['callbackUrl'];

    parse_str((string) parse_url($callbackUrl, PHP_URL_QUERY), $query);

    expect($query['state'])->toBe('state-to-echo')
        ->and($query['code'])->toBeString()->not->toBeEmpty();
});

test('a guest is sent to login and returns to the authorize request afterwards', function (): void {
    User::factory()->create(['email' => 'member@example.com', 'password' => Hash::make('password')]);

    $url = authorizeUrl();

    $this->get($url)->assertRedirect(route('login'));

    $this->post(route('login.store'), [
        'email'    => 'member@example.com',
        'password' => 'password',
    ])->assertRedirect($url);
});

test('a guest who signs in with google returns to the authorize request', function (): void {
    $user = User::factory()->create(['google_id' => 'google-123', 'current_organization_id' => null]);

    mockGoogleUser('google-123', $user->email, $user->name);

    $url = authorizeUrl();

    $this->get($url)->assertRedirect(route('login'));

    $this->get(route('auth.google.callback'))->assertRedirect($url);
});

test('a guest with two-factor enabled must pass the challenge before returning to the authorize request', function (): void {
    $user = User::factory()->withTwoFactor('JBSWY3DPEHPK3PXP')->create([
        'email'    => 'member@example.com',
        'password' => Hash::make('password'),
    ]);

    $url = authorizeUrl();

    $this->get($url)->assertRedirect(route('login'));

    $this->post(route('login.store'), [
        'email'    => 'member@example.com',
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->assertGuest();

    $this->post(route('two-factor.login.store'), ['code' => (new Google2FA())->getCurrentOtp('JBSWY3DPEHPK3PXP')])
        ->assertRedirect($url);

    $this->assertAuthenticatedAs($user);
});

test('a guest with two-factor enabled who signs in with google must pass the challenge before returning to the authorize request', function (): void {
    $user = User::factory()->withTwoFactor('JBSWY3DPEHPK3PXP')->create([
        'google_id'               => 'google-123',
        'current_organization_id' => null,
    ]);

    mockGoogleUser('google-123', $user->email, $user->name);

    $url = authorizeUrl();

    $this->get($url)->assertRedirect(route('login'));

    $this->get(route('auth.google.callback'))->assertRedirect(route('two-factor.login'));

    $this->assertGuest();

    $this->post(route('two-factor.login.store'), ['code' => (new Google2FA())->getCurrentOtp('JBSWY3DPEHPK3PXP')])
        ->assertRedirect($url);

    $this->assertAuthenticatedAs($user);
});

test('a guest completing a pending invitation returns to the authorize request', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    User::factory()->create(['email' => 'invitee@example.com', 'password' => Hash::make('password')]);

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'invitee@example.com',
        'role'            => DefaultOrganizationRoles::MANAGER,
        'invited_by'      => $owner->id,
    ]);

    $url = authorizeUrl();

    $this->get($url)->assertRedirect(route('login'));

    $this->withSession(['pending_invitation_token' => $invitation->token])
        ->post(route('login.store'), [
            'email'    => 'invitee@example.com',
            'password' => 'password',
        ])
        ->assertRedirect($url);
});

test('a guest routed through self-join returns to the authorize request after joining', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    OrganizationAllowedDomain::factory()->create([
        'organization_id' => $organization->id,
        'domain'          => 'acme.com',
        'default_role'    => DefaultOrganizationRoles::MEMBER,
        'created_by'      => $owner->id,
    ]);

    $newcomer = User::factory()->create([
        'email'                   => 'newcomer@acme.com',
        'google_id'               => 'google-456',
        'current_organization_id' => null,
    ]);

    mockGoogleUser('google-456', $newcomer->email, $newcomer->name);

    $url = authorizeUrl();

    $this->get($url)->assertRedirect(route('login'));

    $this->get(route('auth.google.callback'))->assertRedirect(route('join.create'));

    $this->post(route('join.store'), ['organization_id' => $organization->id])
        ->assertRedirect($url);
});

test('an unverified member is sent to verification and is issued no code', function (): void {
    $user = User::factory()->unverified()->create();

    Cache::spy();

    $this->actingAs($user)
        ->get(authorizeUrl())
        ->assertRedirect(route('verification.notice'));

    Cache::shouldNotHaveReceived('put');
});

test('the issued code is bound to the user, the challenge and the redirect uri', function (): void {
    [, $challenge] = pkcePair();

    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(authorizeUrl(['code_challenge' => $challenge]));

    $code = codeFromCallbackUrl($response->viewData('page')['props']['callbackUrl']);

    expect(issuedCodeEntry($code))->toBe([
        'user_id'        => $user->id,
        'code_challenge' => $challenge,
        'redirect_uri'   => config('services.chronos_app.callback_uri'),
    ]);
});

test('the issued code is stored under a hash of itself, never in the clear', function (): void {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(authorizeUrl());

    $code = codeFromCallbackUrl($response->viewData('page')['props']['callbackUrl']);

    expect(Cache::get($code))->toBeNull()
        ->and(Cache::get('desktop-auth-code:' . $code))->toBeNull()
        ->and(issuedCodeEntry($code))->not->toBeNull();
});

test('the issued code expires within two minutes', function (): void {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(authorizeUrl());

    $code = codeFromCallbackUrl($response->viewData('page')['props']['callbackUrl']);

    expect(issuedCodeEntry($code))->not->toBeNull();

    $this->travel(3)->minutes();

    expect(issuedCodeEntry($code))->toBeNull();
});

test('an authorization request missing a required parameter is refused', function (string $missing): void {
    $user = User::factory()->create();

    $query = [
        'state'                 => 'client-state-abc',
        'code_challenge'        => pkcePair()[1],
        'code_challenge_method' => 'S256',
        'redirect_uri'          => config('services.chronos_app.callback_uri'),
    ];

    unset($query[$missing]);

    Cache::spy();

    $response = $this->actingAs($user)->get(route('auth.desktop.authorize', $query));

    $response->assertStatus(400);

    $response->assertInertia(
        fn(Assert $page) => $page
            ->component('auth/desktop-authorized')
            ->where('error', 'invalid_request')
            ->where('callbackUrl', null)
            ->where('email', null),
    );

    Cache::shouldNotHaveReceived('put');
})->with(['state', 'code_challenge', 'code_challenge_method', 'redirect_uri']);

test('a code challenge method other than S256 is refused', function (string $method): void {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->get(authorizeUrl(['code_challenge_method' => $method]));

    $response->assertStatus(400);
    $response->assertInertia(fn(Assert $page) => $page->where('error', 'invalid_request'));
})->with(['plain', 'S512', 's256']);

test('a malformed code challenge is refused', function (string $challenge): void {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(authorizeUrl(['code_challenge' => $challenge]));

    $response->assertStatus(400);
    $response->assertInertia(fn(Assert $page) => $page->where('error', 'invalid_request'));
})->with([
    'too short'            => 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw',
    'too long'             => 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cMx',
    'base64 not base64url' => 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw+c=',
]);

test('a redirect uri that is not the configured callback is refused', function (string $redirectUri): void {
    $user = User::factory()->create();

    Cache::spy();

    $response = $this->actingAs($user)->get(authorizeUrl(['redirect_uri' => $redirectUri]));

    $response->assertStatus(400);
    $response->assertInertia(fn(Assert $page) => $page->where('error', 'invalid_request'));

    Cache::shouldNotHaveReceived('put');
})->with([
    'same scheme, other host'  => 'chronos-app://evil/callback',
    'same scheme, other path'  => 'chronos-app://auth/callback-evil',
    'configured uri as prefix' => 'chronos-app://auth/callback.evil.test',
    'http attacker origin'     => 'https://evil.test/callback',
    'retired legacy scheme'    => 'dtt-app://auth/callback',
    'other scheme'             => 'evil-app://auth/callback',
]);

/**
 * Records every authorization code written to the cache while the callback runs.
 *
 * @return array<int, string>
 */
function authorizationCodeKeysWrittenBy(Closure $callback): array
{
    $keys = [];

    Event::listen(KeyWritten::class, function (KeyWritten $event) use (&$keys): void {
        if (str_starts_with($event->key, 'desktop-auth-code:')) {
            $keys[] = $event->key;
        }
    });

    $callback();

    return $keys;
}

test('a member without two-factor sees an unauthorized page instead of being handed to the desktop app', function (): void {
    $organization = Organization::factory()->create(['two_factor_required_at' => now()->subMinute()]);
    $member       = activeMemberOf($organization);

    $response = null;

    $codeKeys = authorizationCodeKeysWrittenBy(function () use ($member, &$response): void {
        $response = $this->actingAs($member)->get(authorizeUrl(['state' => 'state-to-echo']));
    });

    expect($codeKeys)->toBeEmpty();

    $response->assertForbidden()
        ->assertInertia(
            fn(Assert $page) => $page
                ->component('auth/desktop-authorized')
                ->where('error', 'two_factor_required')
                ->where('callbackUrl', null)
                ->where('settingsUrl', route('security.edit'))
                ->where('cancelUrl', config('services.chronos_app.callback_uri') . '?state=state-to-echo&error=two_factor_required'),
        );
});

test('a member with two-factor is handed to the desktop app when an organization requires it', function (): void {
    $organization = Organization::factory()->create(['two_factor_required_at' => now()->subMinute()]);
    $member       = User::factory()->withTwoFactor()->create();
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $response = null;

    $codeKeys = authorizationCodeKeysWrittenBy(function () use ($member, &$response): void {
        $response = $this->actingAs($member)->get(authorizeUrl());
    });

    expect($codeKeys)->toHaveCount(1);

    $response->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('auth/desktop-authorized')->where('error', null));
});

test('a requirement in one organization blocks the desktop sign-in even when the member also belongs to one that does not require it', function (): void {
    $requiring = Organization::factory()->create(['two_factor_required_at' => now()->subMinute()]);
    $lenient   = Organization::factory()->create();
    $member    = activeMemberOf($requiring);
    $lenient->users()->attach($member, ['role_id' => $lenient->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $this->actingAs($member)
        ->get(authorizeUrl())
        ->assertForbidden()
        ->assertInertia(fn(Assert $page) => $page->where('error', 'two_factor_required'));
});

test('the requirement of an organization the member left does not block the desktop sign-in', function (): void {
    $organization = Organization::factory()->create(['two_factor_required_at' => now()->subMinute()]);
    $member       = activeMemberOf($organization);
    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    $this->actingAs($member)->get(authorizeUrl())->assertOk();
});

test('a member of organizations that do not require two-factor is handed to the desktop app', function (): void {
    $member = activeMemberOf(Organization::factory()->create());

    $this->actingAs($member)->get(authorizeUrl())->assertOk();
});
