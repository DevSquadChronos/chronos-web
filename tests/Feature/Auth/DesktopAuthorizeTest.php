<?php

declare(strict_types = 1);

use App\Models\OrganizationAllowedDomain;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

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
        'redirect_uri'          => config('services.dtt_app.callback_uri'),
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
    expect(Str::before($callbackUrl, '?'))->toBe(config('services.dtt_app.callback_uri'));

    parse_str((string) parse_url($callbackUrl, PHP_URL_QUERY), $query);

    return $query['code'];
}

test('an authenticated verified member is handed a code and the callback deep link', function () {
    $user = User::factory()->create(['email' => 'member@example.com']);

    $response = $this->actingAs($user)->get(authorizeUrl());

    $response->assertOk();

    $response->assertInertia(
        fn(Assert $page) => $page
            ->component('auth/desktop-authorized')
            ->where('email', 'member@example.com')
            ->where('error', null)
            ->where('callbackUrl', fn(string $url): bool => str_starts_with($url, 'dtt-app://auth/callback?code=')),
    );
});

test('the page names the signed-in email and the deep link carries the state back', function () {
    $user = User::factory()->create(['email' => 'member@example.com']);

    $response = $this->actingAs($user)->get(authorizeUrl(['state' => 'state-to-echo']));

    $callbackUrl = $response->viewData('page')['props']['callbackUrl'];

    parse_str((string) parse_url($callbackUrl, PHP_URL_QUERY), $query);

    expect($query['state'])->toBe('state-to-echo');
    expect($query['code'])->toBeString()->not->toBeEmpty();
});

test('a guest is sent to login and returns to the authorize request afterwards', function () {
    User::factory()->create(['email' => 'member@example.com', 'password' => Hash::make('password')]);

    $url = authorizeUrl();

    $this->get($url)->assertRedirect(route('login'));

    $this->post(route('login.store'), [
        'email'    => 'member@example.com',
        'password' => 'password',
    ])->assertRedirect($url);
});

test('a guest who signs in with google returns to the authorize request', function () {
    $user = User::factory()->create(['google_id' => 'google-123', 'current_organization_id' => null]);

    mockGoogleUser('google-123', $user->email, $user->name);

    $url = authorizeUrl();

    $this->get($url)->assertRedirect(route('login'));

    $this->get(route('auth.google.callback'))->assertRedirect($url);
});

test('a guest completing a pending invitation returns to the authorize request', function () {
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

test('a guest routed through self-join returns to the authorize request after joining', function () {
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

test('an unverified member is sent to verification and is issued no code', function () {
    $user = User::factory()->unverified()->create();

    Cache::spy();

    $this->actingAs($user)
        ->get(authorizeUrl())
        ->assertRedirect(route('verification.notice'));

    Cache::shouldNotHaveReceived('put');
});

test('the issued code is bound to the user, the challenge and the redirect uri', function () {
    [, $challenge] = pkcePair();

    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(authorizeUrl(['code_challenge' => $challenge]));

    $code = codeFromCallbackUrl($response->viewData('page')['props']['callbackUrl']);

    expect(issuedCodeEntry($code))->toBe([
        'user_id'        => $user->id,
        'code_challenge' => $challenge,
        'redirect_uri'   => config('services.dtt_app.callback_uri'),
    ]);
});

test('the issued code is stored under a hash of itself, never in the clear', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(authorizeUrl());

    $code = codeFromCallbackUrl($response->viewData('page')['props']['callbackUrl']);

    expect(Cache::get($code))->toBeNull();
    expect(Cache::get('desktop-auth-code:' . $code))->toBeNull();
    expect(issuedCodeEntry($code))->not->toBeNull();
});

test('the issued code expires within two minutes', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(authorizeUrl());

    $code = codeFromCallbackUrl($response->viewData('page')['props']['callbackUrl']);

    expect(issuedCodeEntry($code))->not->toBeNull();

    $this->travel(3)->minutes();

    expect(issuedCodeEntry($code))->toBeNull();
});
