<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\TrackingSession;
use Illuminate\Support\Str;

test('a successful time report increments the session unsynced elapsed time', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $response = $this->withHeaders(tokenHeaderFor($member))->patchJson(
        "/api/organizations/{$organization->slug}/tracking/sessions/{$session->client_session_id}/time",
        ['elapsed_ms' => 60000, 'captured_at' => now()->toIso8601String()],
    );

    $response->assertNoContent();

    $organization->run(function () use ($session) {
        expect(TrackingSession::query()->find($session->id)->unsynced_elapsed_ms)->toBe(60000);
    });
});

test('two accepted time reports sum their elapsed time', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $this->withHeaders(tokenHeaderFor($member))->patchJson(
        "/api/organizations/{$organization->slug}/tracking/sessions/{$session->client_session_id}/time",
        ['elapsed_ms' => 60000, 'captured_at' => now()->toIso8601String()],
    )->assertNoContent();

    $this->withHeaders(tokenHeaderFor($member))->patchJson(
        "/api/organizations/{$organization->slug}/tracking/sessions/{$session->client_session_id}/time",
        ['elapsed_ms' => 45500, 'captured_at' => now()->addMinute()->toIso8601String()],
    )->assertNoContent();

    $organization->run(function () use ($session) {
        expect(TrackingSession::query()->find($session->id)->unsynced_elapsed_ms)->toBe(105500);
    });
});

test('an elapsed_ms outside the valid range is rejected', function (int $elapsedMs) {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $response = $this->withHeaders(tokenHeaderFor($member))->patchJson(
        "/api/organizations/{$organization->slug}/tracking/sessions/{$session->client_session_id}/time",
        ['elapsed_ms' => $elapsedMs, 'captured_at' => now()->toIso8601String()],
    );

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('elapsed_ms');
})->with([0, -1, 90001]);

test('a malformed captured_at is rejected', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $response = $this->withHeaders(tokenHeaderFor($member))->patchJson(
        "/api/organizations/{$organization->slug}/tracking/sessions/{$session->client_session_id}/time",
        ['elapsed_ms' => 60000, 'captured_at' => now()->utc()->format('Y-m-d\TH:i:s\Z')],
    );

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('captured_at');
});

test('an unknown client session id returns 404', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->patchJson(
        "/api/organizations/{$organization->slug}/tracking/sessions/" . Str::uuid() . '/time',
        ['elapsed_ms' => 60000, 'captured_at' => now()->toIso8601String()],
    );

    $response->assertStatus(404);
});

test('a session belonging to another organization member is refused', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $owner        = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($owner)->create());

    $response = $this->withHeaders(tokenHeaderFor($member))->patchJson(
        "/api/organizations/{$organization->slug}/tracking/sessions/{$session->client_session_id}/time",
        ['elapsed_ms' => 60000, 'captured_at' => now()->toIso8601String()],
    );

    $response->assertStatus(403);

    $organization->run(fn() => expect(TrackingSession::query()->find($session->id)->unsynced_elapsed_ms)->toBe(0));
});

test('an unauthenticated request is refused', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $response = $this->patchJson(
        "/api/organizations/{$organization->slug}/tracking/sessions/{$session->client_session_id}/time",
        ['elapsed_ms' => 60000, 'captured_at' => now()->toIso8601String()],
    );

    $response->assertStatus(401);
});
