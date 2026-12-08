<?php

declare(strict_types = 1);

use App\Enums\MeetingApp;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\TrackingSession;
use App\Models\TrackingSubmission;
use Illuminate\Support\Str;

function activityStoreUrl(Organization | string $organization, string $clientSessionId): string
{
    $slug = $organization instanceof Organization ? $organization->slug : $organization;

    return "/api/organizations/{$slug}/tracking/sessions/{$clientSessionId}/activity";
}

test('a successful activity report is stored for the tracking session', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        activityStoreUrl($organization, $session->client_session_id),
        [
            'mouse_activity_percent'    => 40,
            'keyboard_activity_percent' => 71,
            'captured_at'               => now()->toIso8601String(),
        ],
    );

    $response->assertAccepted();

    $organization->run(function () use ($session): void {
        expect(Activity::query()->where('tracking_session_id', $session->id)->count())->toBe(1);

        $activity = Activity::query()->first();
        expect($activity->mouse_activity_percent)->toBe(40)
            ->and($activity->keyboard_activity_percent)->toBe(71);
    });
});

test('mouse and keyboard activity percent are independent of each other', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        activityStoreUrl($organization, $session->client_session_id),
        [
            'mouse_activity_percent'    => 100,
            'keyboard_activity_percent' => 0,
            'captured_at'               => now()->toIso8601String(),
        ],
    );

    $response->assertAccepted();
});

test('two reports for the same tracking session are both stored', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        activityStoreUrl($organization, $session->client_session_id),
        ['mouse_activity_percent' => 40, 'keyboard_activity_percent' => 71, 'captured_at' => now()->toIso8601String()],
    )->assertAccepted();

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        activityStoreUrl($organization, $session->client_session_id),
        ['mouse_activity_percent' => 20, 'keyboard_activity_percent' => 40, 'captured_at' => now()->addMinutes(5)->toIso8601String()],
    )->assertAccepted();

    $organization->run(fn() => expect(Activity::query()->count())->toBe(2));
});

test('a mouse activity percent outside the valid range is rejected', function (int $mouseActivityPercent): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        activityStoreUrl($organization, $session->client_session_id),
        ['mouse_activity_percent' => $mouseActivityPercent, 'keyboard_activity_percent' => 50, 'captured_at' => now()->toIso8601String()],
    );

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('mouse_activity_percent');
})->with([-1, 101]);

test('a keyboard activity percent outside the valid range is rejected', function (int $keyboardActivityPercent): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        activityStoreUrl($organization, $session->client_session_id),
        ['mouse_activity_percent' => 50, 'keyboard_activity_percent' => $keyboardActivityPercent, 'captured_at' => now()->toIso8601String()],
    );

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('keyboard_activity_percent');
})->with([-1, 101]);

test('keystroke and mouse movement counts are stored with the activity report', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        activityStoreUrl($organization, $session->client_session_id),
        ['mouse_activity_percent' => 40, 'keyboard_activity_percent' => 71, 'keystrokes' => 57, 'mouse_movements' => 210, 'captured_at' => now()->toIso8601String()],
    )->assertAccepted();

    $organization->run(function (): void {
        expect(TrackingSubmission::query()->sole()->payload)
            ->toMatchArray(['keystrokes' => 57, 'mouse_movements' => 210]);

        $activity = Activity::query()->sole();
        expect($activity->keystrokes)->toBe(57)
            ->and($activity->mouse_movements)->toBe(210);
    });
});

test('an activity report without counts is still accepted and stores no counts', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        activityStoreUrl($organization, $session->client_session_id),
        ['mouse_activity_percent' => 40, 'keyboard_activity_percent' => 71, 'captured_at' => now()->toIso8601String()],
    )->assertAccepted();

    $organization->run(function (): void {
        $activity = Activity::query()->sole();
        expect($activity->keystrokes)->toBeNull()
            ->and($activity->mouse_movements)->toBeNull();
    });
});

test('activity counts outside the valid range are rejected', function (string $field, int $value): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        activityStoreUrl($organization, $session->client_session_id),
        ['mouse_activity_percent' => 50, 'keyboard_activity_percent' => 50, $field => $value, 'captured_at' => now()->toIso8601String()],
    );

    $response->assertStatus(422);
    $response->assertJsonValidationErrors($field);
})->with([
    ['keystrokes', -1],
    ['keystrokes', 1_000_001],
    ['mouse_movements', -1],
    ['mouse_movements', 1_000_001],
]);

test('a malformed captured_at is rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        activityStoreUrl($organization, $session->client_session_id),
        ['mouse_activity_percent' => 50, 'keyboard_activity_percent' => 50, 'captured_at' => now()->utc()->format('Y-m-d\TH:i:s\Z')],
    );

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('captured_at');
});

test('an unknown client session id returns 404', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        activityStoreUrl($organization, (string) Str::uuid()),
        ['mouse_activity_percent' => 50, 'keyboard_activity_percent' => 50, 'captured_at' => now()->toIso8601String()],
    );

    $response->assertStatus(404);
});

test('a session belonging to another organization member is refused', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $owner        = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($owner)->create());

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        activityStoreUrl($organization, $session->client_session_id),
        ['mouse_activity_percent' => 50, 'keyboard_activity_percent' => 50, 'captured_at' => now()->toIso8601String()],
    );

    $response->assertStatus(403);

    $organization->run(fn() => expect(Activity::query()->count())->toBe(0));
});

test('an unauthenticated request is refused', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $response = $this->postJson(
        activityStoreUrl($organization, $session->client_session_id),
        ['mouse_activity_percent' => 50, 'keyboard_activity_percent' => 50, 'captured_at' => now()->toIso8601String()],
    );

    $response->assertStatus(401);
});

test('a meeting app is stored with the activity report', function (MeetingApp $meetingApp): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        activityStoreUrl($organization, $session->client_session_id),
        ['mouse_activity_percent' => 0, 'keyboard_activity_percent' => 0, 'meeting_app' => $meetingApp->value, 'captured_at' => now()->toIso8601String()],
    )->assertAccepted();

    $organization->run(fn() => expect(Activity::query()->sole()->meeting_app)->toBe($meetingApp));
})->with(MeetingApp::cases());

test('an activity report without a meeting app stores none', function (?array $meetingApp): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        activityStoreUrl($organization, $session->client_session_id),
        ['mouse_activity_percent' => 40, 'keyboard_activity_percent' => 71, 'captured_at' => now()->toIso8601String()] + $meetingApp,
    )->assertAccepted();

    $organization->run(fn() => expect(Activity::query()->sole()->meeting_app)->toBeNull());
})->with([
    'omitted' => [[]],
    'null'    => [['meeting_app' => null]],
]);

test('a meeting app outside the known list is rejected and nothing is stored', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        activityStoreUrl($organization, $session->client_session_id),
        ['mouse_activity_percent' => 40, 'keyboard_activity_percent' => 71, 'meeting_app' => 'Weekly sync - Q4 roadmap', 'captured_at' => now()->toIso8601String()],
    );

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('meeting_app');

    $organization->run(fn() => expect(Activity::query()->count())->toBe(0)
        ->and(TrackingSubmission::query()->count())->toBe(0));
});
