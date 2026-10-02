<?php

declare(strict_types = 1);

use App\Models\User;
use Illuminate\Broadcasting\BroadcastManager;

beforeEach(function () {
    config([
        'sanctum.stateful'                       => ['dtt-admin.test'],
        'broadcasting.default'                   => 'reverb',
        'broadcasting.connections.reverb.key'    => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
    ]);

    // Channels were registered on the default (null) driver at boot; register them on the reverb driver too.
    app(BroadcastManager::class)->purge();

    require base_path('routes/channels.php');
});

function broadcastingAuth(string $channel, ?User $user = null): Illuminate\Testing\TestResponse
{
    $headers = $user instanceof User ? tokenHeaderFor($user) : [];

    return test()->withHeaders($headers)->postJson('/broadcasting/auth', [
        'socket_id'    => '1234.5678',
        'channel_name' => $channel,
    ]);
}

test('an unauthenticated request cannot authorize a channel', function () {
    $user = User::factory()->create();

    broadcastingAuth("private-App.Models.User.{$user->id}")->assertUnauthorized();
});

test('a revoked token cannot authorize a channel', function () {
    $user  = User::factory()->create();
    $token = $user->createToken('test');

    $plainTextToken = $token->plainTextToken;
    $token->accessToken->delete();

    test()->withHeader('Authorization', "Bearer {$plainTextToken}")
        ->postJson('/broadcasting/auth', [
            'socket_id'    => '1234.5678',
            'channel_name' => "private-App.Models.User.{$user->id}",
        ])
        ->assertUnauthorized();
});

test('an unrecognized token cannot authorize a channel', function () {
    test()->withHeader('Authorization', 'Bearer garbage-token')
        ->postJson('/broadcasting/auth', [
            'socket_id'    => '1234.5678',
            'channel_name' => 'private-App.Models.User.1',
        ])
        ->assertUnauthorized();
});

test('the broadcasting auth endpoint is rate limited', function () {
    $user = User::factory()->create();

    broadcastingAuth("private-App.Models.User.{$user->id}", $user)->assertHeader('X-RateLimit-Limit', '60');
});

test('a user can authorize their own channel', function () {
    $user = User::factory()->create();

    broadcastingAuth("private-App.Models.User.{$user->id}", $user)
        ->assertOk()
        ->assertJsonStructure(['auth']);
});

test('a user cannot authorize another users channel', function () {
    $user  = User::factory()->create();
    $other = User::factory()->create();

    broadcastingAuth("private-App.Models.User.{$other->id}", $user)->assertForbidden();
});

test('a channel of a user that does not exist is refused the same way', function () {
    $user = User::factory()->create();

    broadcastingAuth('private-App.Models.User.999999', $user)->assertForbidden();
});

test('a user in another organization cannot authorize the channel', function () {
    $owner = User::factory()->withOrganization()->create();
    $other = User::factory()->withOrganization()->create();

    broadcastingAuth("private-App.Models.User.{$other->id}", $owner)->assertForbidden();
});

test('malformed channel ids are refused', function (string $suffix) {
    $user = User::factory()->create();

    broadcastingAuth("private-App.Models.User.{$user->id}{$suffix}", $user)->assertForbidden();
})->with(['trailing letters' => ['abc'], 'decimal' => ['.0']]);

test('a leading zero id is refused', function () {
    $user = User::factory()->create();

    broadcastingAuth("private-App.Models.User.0{$user->id}", $user)->assertForbidden();
});

function webBroadcastingAuth(string $channel, ?User $user = null): Illuminate\Testing\TestResponse
{
    $request = $user instanceof User ? test()->actingAs($user) : test();

    return $request->withHeader('Referer', 'https://dtt-admin.test/')->postJson('/broadcasting/auth', [
        'socket_id'    => '1234.5678',
        'channel_name' => $channel,
    ]);
}

/** @return array<int, string> */
function responseCookieNames(Illuminate\Testing\TestResponse $response): array
{
    return array_map(fn($cookie) => $cookie->getName(), $response->baseResponse->headers->getCookies());
}

test('the web admin cannot authorize a channel without a session', function () {
    $user = User::factory()->create();

    webBroadcastingAuth("private-App.Models.User.{$user->id}")->assertUnauthorized();
});

test('a signed-in web user can authorize their own channel', function () {
    $user = User::factory()->create();

    webBroadcastingAuth("private-App.Models.User.{$user->id}", $user)
        ->assertOk()
        ->assertJsonStructure(['auth']);
});

test('a signed-in web user cannot authorize another users channel', function () {
    $user  = User::factory()->create();
    $other = User::factory()->create();

    webBroadcastingAuth("private-App.Models.User.{$other->id}", $user)->assertForbidden();
});

test('a request from the web admin origin gets a session', function () {
    $user = User::factory()->create();

    expect(responseCookieNames(webBroadcastingAuth("private-App.Models.User.{$user->id}", $user)))
        ->toContain(config('session.cookie'));
});

test('a tracker app request does not get a session', function () {
    $user = User::factory()->create();

    expect(responseCookieNames(broadcastingAuth("private-App.Models.User.{$user->id}", $user)))
        ->not->toContain(config('session.cookie'));
});

test('the web admin does not need a csrf token to authorize a channel', function () {
    $user = User::factory()->create();

    // CSRF checks are skipped while the app runs as "testing", so turn them on for this request.
    app()['env'] = 'production';

    webBroadcastingAuth("private-App.Models.User.{$user->id}", $user)->assertOk();
});
