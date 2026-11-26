<?php

declare(strict_types = 1);

use App\Models\User;
use Illuminate\Broadcasting\BroadcastManager;

beforeEach(function (): void {
    config([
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

    return test()->withHeaders($headers)->postJson('/api/broadcasting/auth', [
        'socket_id'    => '1234.5678',
        'channel_name' => $channel,
    ]);
}

test('an unauthenticated request cannot authorize a channel', function (): void {
    $user = User::factory()->create();

    broadcastingAuth("private-users.{$user->id}")->assertUnauthorized();
});

test('a revoked token cannot authorize a channel', function (): void {
    $user  = User::factory()->create();
    $token = $user->createToken('test');

    $plainTextToken = $token->plainTextToken;
    $token->accessToken->delete();

    test()->withHeader('Authorization', "Bearer {$plainTextToken}")
        ->postJson('/api/broadcasting/auth', [
            'socket_id'    => '1234.5678',
            'channel_name' => "private-users.{$user->id}",
        ])
        ->assertUnauthorized();
});

test('an unrecognized token cannot authorize a channel', function (): void {
    test()->withHeader('Authorization', 'Bearer garbage-token')
        ->postJson('/api/broadcasting/auth', [
            'socket_id'    => '1234.5678',
            'channel_name' => 'private-users.1',
        ])
        ->assertUnauthorized();
});

test('the broadcasting auth endpoint is rate limited', function (): void {
    $user = User::factory()->create();

    broadcastingAuth("private-users.{$user->id}", $user)->assertHeader('X-RateLimit-Limit', '60');
});

test('a user can authorize their own channel', function (): void {
    $user = User::factory()->create();

    broadcastingAuth("private-users.{$user->id}", $user)
        ->assertOk()
        ->assertJsonStructure(['auth']);
});

test('a user cannot authorize another users channel', function (): void {
    $user  = User::factory()->create();
    $other = User::factory()->create();

    broadcastingAuth("private-users.{$other->id}", $user)->assertForbidden();
});

test('a channel of a user that does not exist is refused the same way', function (): void {
    $user = User::factory()->create();

    broadcastingAuth('private-users.999999', $user)->assertForbidden();
});

test('a user in another organization cannot authorize the channel', function (): void {
    $owner = User::factory()->withOrganization()->create();
    $other = User::factory()->withOrganization()->create();

    broadcastingAuth("private-users.{$other->id}", $owner)->assertForbidden();
});

test('malformed channel ids are refused', function (string $suffix): void {
    $user = User::factory()->create();

    broadcastingAuth("private-users.{$user->id}{$suffix}", $user)->assertForbidden();
})->with(['trailing letters' => ['abc'], 'decimal' => ['.0']]);

test('a leading zero id is refused', function (): void {
    $user = User::factory()->create();

    broadcastingAuth("private-users.0{$user->id}", $user)->assertForbidden();
});

function webBroadcastingAuth(string $channel, ?User $user = null): Illuminate\Testing\TestResponse
{
    $request = $user instanceof User ? test()->actingAs($user) : test();

    return $request->postJson('/broadcasting/auth', [
        'socket_id'    => '1234.5678',
        'channel_name' => $channel,
    ]);
}

test('a guest on the web is sent to login instead of authorizing a channel', function (): void {
    $user = User::factory()->create();

    webBroadcastingAuth("private-users.{$user->id}")->assertRedirect(route('login'));
});

test('a signed-in web user can authorize their own channel', function (): void {
    $user = User::factory()->create();

    webBroadcastingAuth("private-users.{$user->id}", $user)
        ->assertOk()
        ->assertJsonStructure(['auth']);
});

test('a signed-in web user cannot authorize another users channel', function (): void {
    $user  = User::factory()->create();
    $other = User::factory()->create();

    webBroadcastingAuth("private-users.{$other->id}", $user)->assertForbidden();
});

test('the web broadcasting auth endpoint is rate limited', function (): void {
    $user = User::factory()->create();

    webBroadcastingAuth("private-users.{$user->id}", $user)->assertHeader('X-RateLimit-Limit', '60');
});

test('the web admin does not need a csrf token to authorize a channel', function (): void {
    $user = User::factory()->create();

    // CSRF checks are skipped while the app runs as "testing", so turn them on for this request.
    app()['env'] = 'production';

    webBroadcastingAuth("private-users.{$user->id}", $user)->assertOk();
});

test('an mcp token cannot authorize a channel', function (): void {
    $user = User::factory()->withOrganization()->create();

    test()->withHeader('Authorization', 'Bearer ' . mcpTokenFor($user, $user->currentOrganization))
        ->postJson('/api/broadcasting/auth', [
            'socket_id'    => '1234.5678',
            'channel_name' => "private-users.{$user->id}",
        ])
        ->assertForbidden();
});

test('an owner can authorize the time doctor progress channel of their organization', function (): void {
    $owner = User::factory()->withOrganization()->create();

    webBroadcastingAuth("private-organizations.{$owner->currentOrganization->id}.time-doctor.progress", $owner)
        ->assertOk()
        ->assertJsonStructure(['auth']);
});

test('a member who cannot manage integrations cannot authorize the time doctor progress channel', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $member = activeMemberOf($owner->currentOrganization);

    webBroadcastingAuth("private-organizations.{$owner->currentOrganization->id}.time-doctor.progress", $member)->assertForbidden();
});

test('an admin of another organization cannot authorize the time doctor progress channel', function (): void {
    $owner = User::factory()->withOrganization()->create();
    $other = User::factory()->withOrganization()->create();

    webBroadcastingAuth("private-organizations.{$owner->currentOrganization->id}.time-doctor.progress", $other)->assertForbidden();
});

test('malformed or unknown organization ids are refused on the time doctor progress channel', function (string $organizationId): void {
    $owner = User::factory()->withOrganization()->create();

    webBroadcastingAuth("private-organizations.{$organizationId}.time-doctor.progress", $owner)->assertForbidden();
})->with(['unknown' => ['999999'], 'trailing letters' => ['1abc'], 'leading zero' => ['01']]);
