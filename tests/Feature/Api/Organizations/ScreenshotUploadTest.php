<?php

declare(strict_types = 1);

use App\Enums\TrackingSubmissionStatus;
use App\Models\Activity;
use App\Models\MonitoringSetting;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\TrackingSessionPeriod;
use App\Models\TrackingSubmission;
use App\Support\DefaultOrganizationRoles;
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

function newClientId(): string
{
    return (string) Str::uuid();
}

test('a successful upload persists the file and creates a screenshot for the open period', function (): void {
    Storage::fake(config('filesystems.default'));

    $organization                                = Organization::factory()->create();
    $member                                      = activeMemberOf($organization);
    ['session' => $session, 'period' => $period] = openTrackingPeriodFor($organization, $member);

    $clientId = newClientId();

    $response = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        [
            'image'         => UploadedFile::fake()->image('screenshot.png'),
            'captured_at'   => now()->toIso8601String(),
            'display_index' => 0,
            'client_id'     => $clientId,
        ],
    );

    $response->assertAccepted();

    $organization->run(function () use ($clientId, $period, $member): void {
        $screenshot = Screenshot::query()->where('client_id', $clientId)->sole();

        expect($screenshot->tracking_session_period_id)->toBe($period->id)
            ->and($screenshot->time_entry_id)->toBe($period->time_entry_id)
            ->and($screenshot->user_id)->toBe($member->id)
            ->and($screenshot->disk)->toBe(config('filesystems.default'))
            ->and($screenshot->display_index)->toBe(0)
            ->and($screenshot->thumbnail_path)->toEndWith('.webp');

        Storage::disk(config('filesystems.default'))->assertExists([$screenshot->path, $screenshot->thumbnail_path]);
    });
});

test('a capture outside every tracking period is accepted, then discarded without an error', function (): void {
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
            'client_id'     => newClientId(),
        ],
    );

    $response->assertAccepted();

    $organization->run(function (): void {
        expect(Screenshot::query()->count())->toBe(0);

        $submission = TrackingSubmission::query()->sole();
        expect($submission->status)->toBe(TrackingSubmissionStatus::Failed)
            ->and($submission->failure)->toBe('no_covering_period');

        Storage::disk(config('filesystems.default'))->assertMissing($submission->payload['path']);
    });
});

test('a session belonging to another organization member is refused', function (): void {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    $owner                  = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $owner);

    $response = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        [
            'image'         => UploadedFile::fake()->image('screenshot.png'),
            'captured_at'   => now()->toIso8601String(),
            'display_index' => 0,
            'client_id'     => newClientId(),
        ],
    );

    $response->assertStatus(403);

    $organization->run(fn() => expect(Screenshot::query()->count())->toBe(0));
});

test('an unknown client session id is refused', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, (string) Str::uuid()),
        [
            'image'         => UploadedFile::fake()->image('screenshot.png'),
            'captured_at'   => now()->toIso8601String(),
            'display_index' => 0,
            'client_id'     => newClientId(),
        ],
    );

    $response->assertStatus(403);
});

test('an unauthenticated request is refused', function (): void {
    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $response = $this->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        [
            'image'         => UploadedFile::fake()->image('screenshot.png'),
            'captured_at'   => now()->toIso8601String(),
            'display_index' => 0,
            'client_id'     => newClientId(),
        ],
    );

    $response->assertStatus(401);
});

test('a file with an unsupported type is rejected', function (): void {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        [
            'image'         => UploadedFile::fake()->create('screenshot.pdf', 100),
            'captured_at'   => now()->toIso8601String(),
            'display_index' => 0,
            'client_id'     => newClientId(),
        ],
    );

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('image');
});

test('a file larger than the allowed size is rejected', function (): void {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        [
            'image'         => UploadedFile::fake()->image('screenshot.png')->size(10241),
            'captured_at'   => now()->toIso8601String(),
            'display_index' => 0,
            'client_id'     => newClientId(),
        ],
    );

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('image');
});

test('resending the same client_id updates the existing row instead of duplicating it (DTT-103)', function (): void {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $clientId = newClientId();

    $first = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        [
            'image'         => UploadedFile::fake()->image('first.png'),
            'captured_at'   => now()->toIso8601String(),
            'display_index' => 0,
            'client_id'     => $clientId,
        ],
    );

    $first->assertAccepted();

    $firstScreenshotId = $organization->run(fn() => Screenshot::query()->where('client_id', $clientId)->sole()->id);

    $second = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        [
            'image'         => UploadedFile::fake()->image('second.png'),
            'captured_at'   => now()->addMinute()->toIso8601String(),
            'display_index' => 0,
            'client_id'     => $clientId,
        ],
    );

    $second->assertAccepted();

    $organization->run(function () use ($clientId, $firstScreenshotId): void {
        expect(Screenshot::query()->count())->toBe(1)
            ->and(Screenshot::query()->where('client_id', $clientId)->count())->toBe(1)
            ->and(Screenshot::query()->where('client_id', $clientId)->sole()->id)->toBe($firstScreenshotId);
    });
});

test('a member cannot overwrite another member screenshot by reusing its client_id', function (): void {
    Storage::fake(config('filesystems.default'));

    $organization                   = Organization::factory()->create();
    $owner                          = activeMemberOf($organization);
    $intruder                       = activeMemberOf($organization);
    ['session' => $ownerSession]    = openTrackingPeriodFor($organization, $owner);
    ['session' => $intruderSession] = openTrackingPeriodFor($organization, $intruder);

    $clientId = newClientId();

    $this->withHeaders(tokenHeaderFor($owner))->post(
        screenshotUploadUrl($organization, $ownerSession->client_session_id),
        [
            'image'         => UploadedFile::fake()->image('owner.png'),
            'captured_at'   => now()->toIso8601String(),
            'display_index' => 0,
            'client_id'     => $clientId,
        ],
    )->assertAccepted();

    $ownerScreenshot = $organization->run(fn() => Screenshot::query()->where('client_id', $clientId)->sole());
    $ownerImage      = Storage::disk(config('filesystems.default'))->get($ownerScreenshot->path);

    $response = $this->withHeaders(tokenHeaderFor($intruder))->post(
        screenshotUploadUrl($organization, $intruderSession->client_session_id),
        [
            'image'         => UploadedFile::fake()->image('intruder.png', 40, 40),
            'captured_at'   => now()->toIso8601String(),
            'display_index' => 0,
            'client_id'     => $clientId,
        ],
    );

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors('client_id');

    $organization->run(function () use ($clientId, $ownerScreenshot, $owner): void {
        $screenshot = Screenshot::query()->where('client_id', $clientId)->sole();

        expect($screenshot->user_id)->toBe($owner->id)
            ->and($screenshot->path)->toBe($ownerScreenshot->path);
    });

    expect(Storage::disk(config('filesystems.default'))->get($ownerScreenshot->path))->toBe($ownerImage);
});

test('two uploads with different client_ids create two separate rows, even with identical metadata (DTT-103)', function (): void {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $capturedAt = now()->toIso8601String();

    foreach ([newClientId(), newClientId()] as $clientId) {
        $response = $this->withHeaders(tokenHeaderFor($member))->post(
            screenshotUploadUrl($organization, $session->client_session_id),
            [
                'image'         => UploadedFile::fake()->image('screenshot.png'),
                'captured_at'   => $capturedAt,
                'display_index' => 0,
                'client_id'     => $clientId,
            ],
        );

        $response->assertAccepted();
    }

    $organization->run(fn() => expect(Screenshot::query()->count())->toBe(2));
});

test('a malformed client_id is rejected without creating a row (DTT-103)', function (): void {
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

test('an upload without a client_id is rejected (DTT-103)', function (): void {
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

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('client_id');

    $organization->run(fn() => expect(Screenshot::query()->count())->toBe(0));
});

test('the keyboard and mouse activity percentages are averaged from activity rows within the capture window', function (): void {
    Storage::fake(config('filesystems.default'));

    $organization                                = Organization::factory()->create();
    $member                                      = activeMemberOf($organization);
    ['session' => $session, 'period' => $period] = openTrackingPeriodFor($organization, $member);

    $capturedAt = now();

    $organization->run(function () use ($session, $capturedAt): void {
        Activity::factory()->create([
            'tracking_session_id'       => $session->id,
            'captured_at'               => $capturedAt->copy()->subMinutes(2),
            'mouse_activity_percent'    => 80,
            'keyboard_activity_percent' => 40,
        ]);
        Activity::factory()->create([
            'tracking_session_id'       => $session->id,
            'captured_at'               => $capturedAt->copy()->subMinutes(5),
            'mouse_activity_percent'    => 60,
            'keyboard_activity_percent' => 20,
        ]);
    });

    $clientId = newClientId();

    $response = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        [
            'image'         => UploadedFile::fake()->image('screenshot.png'),
            'captured_at'   => $capturedAt->toIso8601String(),
            'display_index' => 0,
            'client_id'     => $clientId,
        ],
    );

    $response->assertAccepted();

    $organization->run(function () use ($clientId): void {
        $screenshot = Screenshot::query()->where('client_id', $clientId)->sole();

        expect($screenshot->mouse_activity_percent)->toBe(70)
            ->and($screenshot->keyboard_activity_percent)->toBe(30);
    });
});

test('the activity split is null when no activity rows fall within the capture window', function (): void {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $clientId = newClientId();

    $response = $this->withHeaders(tokenHeaderFor($member))->post(
        screenshotUploadUrl($organization, $session->client_session_id),
        [
            'image'         => UploadedFile::fake()->image('screenshot.png'),
            'captured_at'   => now()->toIso8601String(),
            'display_index' => 0,
            'client_id'     => $clientId,
        ],
    );

    $response->assertAccepted();

    $organization->run(function () use ($clientId): void {
        $screenshot = Screenshot::query()->where('client_id', $clientId)->sole();

        expect($screenshot->mouse_activity_percent)->toBeNull()
            ->and($screenshot->keyboard_activity_percent)->toBeNull();
    });
});

/** @return array{image: UploadedFile, captured_at: string, display_index: int, client_id: string} */
function screenshotUploadPayload(): array
{
    return [
        'image'         => UploadedFile::fake()->image('screenshot.png'),
        'captured_at'   => now()->toIso8601String(),
        'display_index' => 0,
        'client_id'     => newClientId(),
    ];
}

function expectNoScreenshotStored(Organization $organization): void
{
    expect(Storage::disk(config('filesystems.default'))->allFiles())->toBeEmpty();

    $organization->run(fn() => expect(Screenshot::query()->count())->toBe(0));
}

test('an upload is refused when the organization turned off screenshot capture', function (): void {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $organization->run(fn() => MonitoringSetting::storeForOrganization(['screenshot_capture' => false]));

    $this->withHeaders(tokenHeaderFor($member))
        ->post(screenshotUploadUrl($organization, $session->client_session_id), screenshotUploadPayload())
        ->assertForbidden();

    expectNoScreenshotStored($organization);
    $organization->run(fn() => expect(TrackingSubmission::query()->count())->toBe(0));
});

test('an upload for a pending session is refused when screenshot capture is off', function (): void {
    Storage::fake(config('filesystems.default'));

    $organization    = Organization::factory()->create();
    $member          = activeMemberOf($organization);
    $clientSessionId = (string) Str::uuid();

    $organization->run(function () use ($member, $clientSessionId): void {
        TrackingSubmission::factory()->session()->pending()->forSession($clientSessionId)->create(['user_id' => $member->id]);
        MonitoringSetting::storeForOrganization(['screenshot_capture' => false]);
    });

    $this->withHeaders(tokenHeaderFor($member))
        ->post(screenshotUploadUrl($organization, $clientSessionId), screenshotUploadPayload())
        ->assertForbidden();

    expectNoScreenshotStored($organization);
    $organization->run(fn() => expect(TrackingSubmission::query()->count())->toBe(1));
});

test('an upload is refused when the member role turned off screenshot capture', function (): void {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $organization->run(function (): void {
        $role = Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail();

        MonitoringSetting::storeForOrganization(['screenshot_capture' => true]);
        MonitoringSetting::storeForRole($role, ['screenshot_capture' => false]);
    });

    $this->withHeaders(tokenHeaderFor($member))
        ->post(screenshotUploadUrl($organization, $session->client_session_id), screenshotUploadPayload())
        ->assertForbidden();

    expectNoScreenshotStored($organization);
});

test('an upload is refused when the member override turns off screenshot capture', function (): void {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);

    $organization->run(function () use ($member): void {
        MonitoringSetting::storeForOrganization(['screenshot_capture' => true]);
        MonitoringSetting::storeForUser($member, ['screenshot_capture' => false]);
    });

    $this->withHeaders(tokenHeaderFor($member))
        ->post(screenshotUploadUrl($organization, $session->client_session_id), screenshotUploadPayload())
        ->assertForbidden();

    expectNoScreenshotStored($organization);
});

test('a member override enabling screenshot capture wins over a disabled role', function (): void {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);
    $payload                = screenshotUploadPayload();

    $organization->run(function () use ($member): void {
        $role = Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail();

        MonitoringSetting::storeForRole($role, ['screenshot_capture' => false]);
        MonitoringSetting::storeForUser($member, ['screenshot_capture' => true]);
    });

    $this->withHeaders(tokenHeaderFor($member))
        ->post(screenshotUploadUrl($organization, $session->client_session_id), $payload)
        ->assertAccepted();

    $organization->run(fn() => expect(Screenshot::query()->where('client_id', $payload['client_id'])->exists())->toBeTrue());
});

test('uploads are accepted again once screenshot capture is turned back on', function (): void {
    Storage::fake(config('filesystems.default'));

    $organization           = Organization::factory()->create();
    $member                 = activeMemberOf($organization);
    ['session' => $session] = openTrackingPeriodFor($organization, $member);
    $url                    = screenshotUploadUrl($organization, $session->client_session_id);

    $organization->run(fn() => MonitoringSetting::storeForOrganization(['screenshot_capture' => false]));

    $this->withHeaders(tokenHeaderFor($member))->post($url, screenshotUploadPayload())->assertForbidden();

    $organization->run(fn() => MonitoringSetting::storeForOrganization(['screenshot_capture' => true]));

    $payload = screenshotUploadPayload();

    $this->withHeaders(tokenHeaderFor($member))->post($url, $payload)->assertAccepted();

    $organization->run(fn() => expect(Screenshot::query()->where('client_id', $payload['client_id'])->exists())->toBeTrue());
});
