<?php

declare(strict_types = 1);

use App\Enums\IdleReminder;
use App\Enums\ScreenshotInterval;
use App\Models\MonitoringSetting;
use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\TrackingSessionPeriod;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

function screenshotUploadUrl(Organization | string $organization, string $clientSessionId): string
{
    $slug = $organization instanceof Organization ? $organization->slug : $organization;

    return "/api/organizations/{$slug}/tracking/sessions/{$clientSessionId}/screenshots";
}

/** @return array{session: TrackingSession, period: TrackingSessionPeriod} */
function openTrackingPeriodFor(Organization $organization, App\Models\User $member): array
{
    return $organization->run(function () use ($member): array {
        $session   = TrackingSession::factory()->startedBy($member)->create();
        $timeEntry = TimeEntry::factory()->open()->create(['user_id' => $member->id]);
        $period    = TrackingSessionPeriod::factory()->open()->create([
            'tracking_session_id' => $session->id,
            'time_entry_id'       => $timeEntry->id,
        ]);

        return ['session' => $session, 'period' => $period];
    });
}

test('a successful upload persists the file and creates a screenshot for the open period', function () {
    Storage::fake(config('filesystems.default'));

    $organization                                = Organization::factory()->create();
    $member                                      = activeMemberOf($organization);
    ['session' => $session, 'period' => $period] = openTrackingPeriodFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        [
            'image'         => UploadedFile::fake()->image('screenshot.png'),
            'captured_at'   => now()->toIso8601String(),
            'display_index' => 0,
        ],
    );

    $response->assertCreated();
    $screenshotId = $response->json('screenshot.id');

    $organization->run(function () use ($screenshotId, $period) {
        $screenshot = Screenshot::query()->findOrFail($screenshotId);

        expect($screenshot->tracking_session_period_id)->toBe($period->id);
        expect($screenshot->time_entry_id)->toBe($period->time_entry_id);
        expect($screenshot->disk)->toBe(config('filesystems.default'));
        expect($screenshot->display_index)->toBe(0);

        Storage::disk(config('filesystems.default'))->assertExists($screenshot->path);
    });
});

test('resending the same period, moment and display replaces the stored file instead of duplicating', function () {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $capturedAt = now()->toIso8601String();

    $first = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        ['image' => UploadedFile::fake()->image('first.png'), 'captured_at' => $capturedAt, 'display_index' => 0],
    );

    $first->assertCreated();

    $second = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        ['image' => UploadedFile::fake()->image('second.png'), 'captured_at' => $capturedAt, 'display_index' => 0],
    );

    $second->assertOk();
    expect($second->json('screenshot.id'))->toBe($first->json('screenshot.id'));

    $organization->run(function () {
        expect(Screenshot::query()->count())->toBe(1);
    });
});

test('a successful upload response includes the effective monitoring settings', function () {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $organization->run(function () {
        MonitoringSetting::storeForOrganization([
            'screenshot_interval_minutes' => ScreenshotInterval::FiveMinutes->value,
            'blur_screenshots'            => false,
            'idle_reminder_minutes'       => IdleReminder::ThreeMinutes->value,
        ]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        ['image' => UploadedFile::fake()->image('screenshot.png'), 'captured_at' => now()->toIso8601String(), 'display_index' => 0],
    );

    $response->assertCreated();
    $response->assertJsonPath('monitoringSettings.screenshotInterval', ScreenshotInterval::FiveMinutes->value);
    $response->assertJsonPath('monitoringSettings.blurScreenshots', false);
    $response->assertJsonPath('monitoringSettings.idleReminder', IdleReminder::ThreeMinutes->value);
});

test('a configuration change between two uploads is reflected in the next response', function () {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $first = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        ['image' => UploadedFile::fake()->image('first.png'), 'captured_at' => now()->toIso8601String(), 'display_index' => 0],
    );

    $first->assertCreated();
    $first->assertJsonPath('monitoringSettings.blurScreenshots', false);

    $organization->run(function () use ($member) {
        MonitoringSetting::storeForUser($member, ['blur_screenshots' => true]);
    });

    $second = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        ['image' => UploadedFile::fake()->image('second.png'), 'captured_at' => now()->addMinute()->toIso8601String(), 'display_index' => 0],
    );

    $second->assertCreated();
    $second->assertJsonPath('monitoringSettings.blurScreenshots', true);
});

test('a capture outside every tracking period is discarded without an error', function () {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        [
            'image'         => UploadedFile::fake()->image('screenshot.png'),
            'captured_at'   => now()->subDay()->toIso8601String(),
            'display_index' => 0,
        ],
    );

    $response->assertNoContent();

    $organization->run(fn() => expect(Screenshot::query()->count())->toBe(0));
});

test('a session belonging to another organization member is refused', function () {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    $owner                  = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $owner);

    $response = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        ['image' => UploadedFile::fake()->image('screenshot.png'), 'captured_at' => now()->toIso8601String(), 'display_index' => 0],
    );

    $response->assertStatus(403);

    $organization->run(fn() => expect(Screenshot::query()->count())->toBe(0));
});

test('an unknown client session id is refused', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, (string) Str::uuid()),
        ['image' => UploadedFile::fake()->image('screenshot.png'), 'captured_at' => now()->toIso8601String(), 'display_index' => 0],
    );

    $response->assertStatus(403);
});

test('an unauthenticated request is refused', function () {
    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $response = $this->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        ['image' => UploadedFile::fake()->image('screenshot.png'), 'captured_at' => now()->toIso8601String(), 'display_index' => 0],
    );

    $response->assertStatus(401);
});

test('a file with an unsupported type is rejected', function () {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        ['image' => UploadedFile::fake()->create('screenshot.pdf', 100), 'captured_at' => now()->toIso8601String(), 'display_index' => 0],
    );

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('image');
});

test('a file larger than the allowed size is rejected', function () {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        ['image' => UploadedFile::fake()->image('screenshot.png')->size(10241), 'captured_at' => now()->toIso8601String(), 'display_index' => 0],
    );

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('image');
});

test('an activity percentage sent with the capture is stored on the screenshot', function () {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        [
            'image'            => UploadedFile::fake()->image('screenshot.png'),
            'captured_at'      => now()->toIso8601String(),
            'display_index'    => 0,
            'activity_percent' => 87,
        ],
    );

    $response->assertCreated();
    $response->assertJsonPath('screenshot.activityPercent', 87);

    $screenshotId = $response->json('screenshot.id');

    $organization->run(function () use ($screenshotId) {
        expect(Screenshot::query()->findOrFail($screenshotId)->activity_percent)->toBe(87);
    });
});

test('an activity percentage of zero is stored as zero rather than as not measured', function () {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        [
            'image'            => UploadedFile::fake()->image('screenshot.png'),
            'captured_at'      => now()->toIso8601String(),
            'display_index'    => 0,
            'activity_percent' => 0,
        ],
    );

    $response->assertCreated();
    $response->assertJsonPath('screenshot.activityPercent', 0);

    $screenshotId = $response->json('screenshot.id');

    $organization->run(function () use ($screenshotId) {
        expect(Screenshot::query()->findOrFail($screenshotId)->activity_percent)->toBe(0);
    });
});

test('an upload without an activity percentage is stored as not measured rather than as zero', function () {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        [
            'image'         => UploadedFile::fake()->image('screenshot.png'),
            'captured_at'   => now()->toIso8601String(),
            'display_index' => 0,
        ],
    );

    $response->assertCreated();
    $response->assertJsonPath('screenshot.activityPercent', null);

    $screenshotId = $response->json('screenshot.id');

    $organization->run(function () use ($screenshotId) {
        expect(Screenshot::query()->findOrFail($screenshotId)->activity_percent)->toBeNull();
    });
});

test('resending the same capture without an activity percentage keeps the one already stored', function () {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $capturedAt = now()->toIso8601String();

    $first = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        [
            'image'            => UploadedFile::fake()->image('first.png'),
            'captured_at'      => $capturedAt,
            'display_index'    => 0,
            'activity_percent' => 42,
        ],
    );

    $first->assertCreated();

    $second = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        [
            'image'         => UploadedFile::fake()->image('second.png'),
            'captured_at'   => $capturedAt,
            'display_index' => 0,
        ],
    );

    $second->assertOk();
    $second->assertJsonPath('screenshot.activityPercent', 42);

    $organization->run(function () use ($first) {
        expect(Screenshot::query()->findOrFail($first->json('screenshot.id'))->activity_percent)->toBe(42);
    });
});

test('every display of the same capture interval carries the same activity percentage', function () {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $capturedAt = now()->toIso8601String();

    foreach ([0, 1] as $displayIndex) {
        $response = $this->withHeaders(tokenHeaderFor($member))->post(
            screenshotUploadUrl($organization, $session->client_session_id),
            [
                'image'            => UploadedFile::fake()->image("display-{$displayIndex}.png"),
                'captured_at'      => $capturedAt,
                'display_index'    => $displayIndex,
                'activity_percent' => 63,
            ],
        );

        $response->assertCreated();
    }

    $organization->run(function () {
        expect(Screenshot::query()->count())->toBe(2);
        expect(Screenshot::query()->pluck('activity_percent')->all())->toBe([63, 63]);
    });
});

test('resending the same client_id updates the existing row instead of duplicating it (DTT-103)', function () {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $clientId = (string) Str::uuid();

    $first = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        [
            'image'         => UploadedFile::fake()->image('first.png'),
            'captured_at'   => now()->toIso8601String(),
            'display_index' => 0,
            'client_id'     => $clientId,
        ],
    );

    $first->assertCreated();

    $second = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        [
            'image'         => UploadedFile::fake()->image('second.png'),
            'captured_at'   => now()->addMinute()->toIso8601String(),
            'display_index' => 0,
            'client_id'     => $clientId,
        ],
    );

    $second->assertOk();
    expect($second->json('screenshot.id'))->toBe($first->json('screenshot.id'));

    $organization->run(function () use ($clientId) {
        expect(Screenshot::query()->count())->toBe(1);
        expect(Screenshot::query()->where('client_id', $clientId)->count())->toBe(1);
    });
});

test('two uploads with different client_ids create two separate rows, even with identical metadata (DTT-103)', function () {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $capturedAt = now()->toIso8601String();

    foreach ([Str::uuid()->toString(), Str::uuid()->toString()] as $clientId) {
        $response = $this->withHeaders(tokenHeaderFor($member))->post(
            screenshotUploadUrl($organization, $session->client_session_id),
            [
                'image'         => UploadedFile::fake()->image('screenshot.png'),
                'captured_at'   => $capturedAt,
                'display_index' => 0,
                'client_id'     => $clientId,
            ],
        );

        $response->assertCreated();
    }

    $organization->run(fn() => expect(Screenshot::query()->count())->toBe(2));
});

test('a malformed client_id is rejected without creating a row (DTT-103)', function () {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        [
            'image'         => UploadedFile::fake()->image('screenshot.png'),
            'captured_at'   => now()->toIso8601String(),
            'display_index' => 0,
            'client_id'     => 'not-a-uuid',
        ],
    );

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('client_id');

    $organization->run(fn() => expect(Screenshot::query()->count())->toBe(0));
});

test('an upload without a client_id keeps working exactly as before (DTT-103)', function () {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $capturedAt = now()->toIso8601String();

    $first = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        ['image' => UploadedFile::fake()->image('first.png'), 'captured_at' => $capturedAt, 'display_index' => 0],
    );

    $first->assertCreated();

    $second = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        ['image' => UploadedFile::fake()->image('second.png'), 'captured_at' => $capturedAt, 'display_index' => 0],
    );

    $second->assertOk();
    expect($second->json('screenshot.id'))->toBe($first->json('screenshot.id'));

    $organization->run(function () {
        expect(Screenshot::query()->count())->toBe(1);
        expect(Screenshot::query()->first()->client_id)->toBeNull();
    });
});

test('an activity percentage outside the allowed range or of the wrong type is rejected', function (mixed $activityPercent) {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        [
            'image'            => UploadedFile::fake()->image('screenshot.png'),
            'captured_at'      => now()->toIso8601String(),
            'display_index'    => 0,
            'activity_percent' => $activityPercent,
        ],
    );

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('activity_percent');

    $organization->run(fn() => expect(Screenshot::query()->count())->toBe(0));
})->with([
    'above the maximum' => 101,
    'below the minimum' => -1,
    'fractional'        => 50.5,
    'not a number'      => 'high',
]);
