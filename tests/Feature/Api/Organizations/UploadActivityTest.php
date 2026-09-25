<?php

declare(strict_types = 1);

use App\Models\Activity;
use App\Models\Organization;
use App\Models\TrackingSession;
use App\Models\User;
use Illuminate\Support\Str;

function activityUploadUrl(Organization | string $organization, string $clientSessionId): string
{
    $slug = $organization instanceof Organization ? $organization->slug : $organization;

    return "/api/organizations/{$slug}/tracking/sessions/{$clientSessionId}/activity";
}

function trackingSessionFor(Organization $organization, User $member): TrackingSession
{
    return $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());
}

test('a successful activity report is stored for the tracking session', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = trackingSessionFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        activityUploadUrl($organization, $session->client_session_id),
        [
            'activity_percent' => 73,
            'captured_at'      => now()->toIso8601String(),
        ],
    );

    $response->assertCreated();

    $organization->run(function () use ($session) {
        expect(Activity::query()->where('tracking_session_id', $session->id)->count())->toBe(1);
        expect(Activity::query()->first()->activity_percent)->toBe(73);
    });
});

test('a duplicate report for the same captured_at is a safe no-op', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = trackingSessionFor($organization, $member);
    $capturedAt   = now()->toIso8601String();

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        activityUploadUrl($organization, $session->client_session_id),
        ['activity_percent' => 73, 'captured_at' => $capturedAt],
    )->assertCreated();

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        activityUploadUrl($organization, $session->client_session_id),
        ['activity_percent' => 73, 'captured_at' => $capturedAt],
    );

    $response->assertStatus(200);

    $organization->run(fn() => expect(Activity::query()->count())->toBe(1));
});

test('an activity percent outside the valid range is rejected', function (int $activityPercent) {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = trackingSessionFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        activityUploadUrl($organization, $session->client_session_id),
        ['activity_percent' => $activityPercent, 'captured_at' => now()->toIso8601String()],
    );

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('activity_percent');
})->with([-1, 101]);

test('a malformed captured_at is rejected', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = trackingSessionFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        activityUploadUrl($organization, $session->client_session_id),
        ['activity_percent' => 50, 'captured_at' => now()->utc()->format('Y-m-d\TH:i:s\Z')],
    );

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('captured_at');
});

test('an unknown client session id returns 404', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        activityUploadUrl($organization, (string) Str::uuid()),
        ['activity_percent' => 50, 'captured_at' => now()->toIso8601String()],
    );

    $response->assertStatus(404);
});

test('a session belonging to another organization member is refused', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $owner        = activeMemberOf($organization);
    $session      = trackingSessionFor($organization, $owner);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        activityUploadUrl($organization, $session->client_session_id),
        ['activity_percent' => 50, 'captured_at' => now()->toIso8601String()],
    );

    $response->assertStatus(403);

    $organization->run(fn() => expect(Activity::query()->count())->toBe(0));
});

test('an unauthenticated request is refused', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = trackingSessionFor($organization, $member);

    $response = $this->postJson(
        activityUploadUrl($organization, $session->client_session_id),
        ['activity_percent' => 50, 'captured_at' => now()->toIso8601String()],
    );

    $response->assertStatus(401);
});
