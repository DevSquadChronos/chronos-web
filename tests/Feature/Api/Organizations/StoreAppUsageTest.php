<?php

declare(strict_types = 1);

use App\Enums\TrackingSubmissionStatus;
use App\Enums\TrackingSubmissionType;
use App\Enums\UsageKind;
use App\Jobs\ProcessTrackingSubmissions;
use App\Models\AppUsage;
use App\Models\Organization;
use App\Models\TrackingSession;
use App\Models\TrackingSubmission;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;

function appUsageStoreUrl(Organization $organization, string $clientSessionId): string
{
    return "/api/organizations/$organization->slug/tracking/sessions/$clientSessionId/app-usage";
}

/**
 * @param array<int, array<string, mixed>> $entries
 * @return array{captured_at: string, entries: array<int, array<string, mixed>>}
 */
function appUsageReport(array $entries, string $capturedAt = '2026-11-10T14:00:00+00:00'): array
{
    return ['captured_at' => $capturedAt, 'entries' => $entries];
}

test('a usage report is stored for the tracking session', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        appUsageStoreUrl($organization, $session->client_session_id),
        appUsageReport([
            ['kind' => 'application', 'identifier' => 'phpstorm', 'seconds' => 120],
            ['kind' => 'website', 'identifier' => 'github.com', 'seconds' => 45],
        ]),
    )->assertAccepted();

    $organization->run(function () use ($session): void {
        $stored = AppUsage::query()
            ->where('tracking_session_id', $session->id)
            ->orderBy('identifier')
            ->get();

        expect($stored->map(fn(AppUsage $usage): array => [$usage->kind, $usage->identifier, $usage->seconds])->all())
            ->toBe([
                [UsageKind::Website, 'github.com', 45],
                [UsageKind::Application, 'phpstorm', 120],
            ])
            ->and($stored->every(fn(AppUsage $usage): bool => $usage->captured_at->equalTo(CarbonImmutable::parse('2026-11-10T14:00:00+00:00'))))
            ->toBeTrue();
    });
});

test('sending the same report again stores nothing new', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());
    $report       = appUsageReport([
        ['kind' => 'application', 'identifier' => 'phpstorm', 'seconds' => 120],
        ['kind' => 'website', 'identifier' => 'github.com', 'seconds' => 45],
    ]);

    $this->withHeaders(tokenHeaderFor($member))->postJson(appUsageStoreUrl($organization, $session->client_session_id), $report)->assertAccepted();
    $this->withHeaders(tokenHeaderFor($member))->postJson(appUsageStoreUrl($organization, $session->client_session_id), $report)->assertAccepted();

    $organization->run(fn() => expect(AppUsage::query()->count())->toBe(2));
});

test('resending an interval with different seconds keeps the first value', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        appUsageStoreUrl($organization, $session->client_session_id),
        appUsageReport([['kind' => 'application', 'identifier' => 'phpstorm', 'seconds' => 120]]),
    )->assertAccepted();
    $this->withHeaders(tokenHeaderFor($member))->postJson(
        appUsageStoreUrl($organization, $session->client_session_id),
        appUsageReport([['kind' => 'application', 'identifier' => 'phpstorm', 'seconds' => 999]]),
    )->assertAccepted();

    $organization->run(fn() => expect(AppUsage::query()->pluck('seconds')->all())->toBe([120]));
});

test('the same app reported in two intervals is stored twice', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());
    $entries      = [['kind' => 'application', 'identifier' => 'phpstorm', 'seconds' => 120]];

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        appUsageStoreUrl($organization, $session->client_session_id),
        appUsageReport($entries, '2026-11-10T14:00:00+00:00'),
    )->assertAccepted();
    $this->withHeaders(tokenHeaderFor($member))->postJson(
        appUsageStoreUrl($organization, $session->client_session_id),
        appUsageReport($entries, '2026-11-10T14:05:00+00:00'),
    )->assertAccepted();

    $organization->run(fn() => expect(AppUsage::query()->count())->toBe(2));
});

test('identifiers are stored trimmed and lowercase', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        appUsageStoreUrl($organization, $session->client_session_id),
        appUsageReport([
            ['kind' => 'application', 'identifier' => '  PhpStorm ', 'seconds' => 10],
            ['kind' => 'website', 'identifier' => ' GitHub.COM', 'seconds' => 20],
        ]),
    )->assertAccepted();

    $organization->run(fn() => expect(AppUsage::query()->orderBy('identifier')->pluck('identifier')->all())->toBe(['github.com', 'phpstorm']));
});

test('an application name may contain spaces and dots', function (string $name): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        appUsageStoreUrl($organization, $session->client_session_id),
        appUsageReport([['kind' => 'application', 'identifier' => $name, 'seconds' => 30]]),
    )->assertAccepted();

    $organization->run(fn() => expect(AppUsage::query()->count())->toBe(1));
})->with(['Visual Studio Code', 'zoom.us']);

test('an invalid report is rejected whole and stores nothing', function (array $entries, string $errorKey): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        appUsageStoreUrl($organization, $session->client_session_id),
        appUsageReport($entries),
    )->assertUnprocessable()->assertJsonValidationErrors($errorKey);

    $organization->run(fn() => expect(AppUsage::query()->count())->toBe(0));
})->with([
    'unknown kind'                 => [[['kind' => 'game', 'identifier' => 'steam', 'seconds' => 10]], 'entries.0.kind'],
    'missing kind'                 => [[['identifier' => 'steam', 'seconds' => 10]], 'entries.0.kind'],
    'empty identifier'             => [[['kind' => 'application', 'identifier' => '', 'seconds' => 10]], 'entries.0.identifier'],
    'identifier of only spaces'    => [[['kind' => 'application', 'identifier' => '   ', 'seconds' => 10]], 'entries.0.identifier'],
    'identifier longer than 255'   => [[['kind' => 'application', 'identifier' => str()->of('a')->repeat(256)->toString(), 'seconds' => 10]], 'entries.0.identifier'],
    'zero seconds'                 => [[['kind' => 'application', 'identifier' => 'steam', 'seconds' => 0]], 'entries.0.seconds'],
    'more than an hour'            => [[['kind' => 'application', 'identifier' => 'steam', 'seconds' => 3601]], 'entries.0.seconds'],
    'seconds that is not a number' => [[['kind' => 'application', 'identifier' => 'steam', 'seconds' => 'many']], 'entries.0.seconds'],
    'site with a path'             => [[['kind' => 'website', 'identifier' => 'github.com/user', 'seconds' => 10]], 'entries.0.identifier'],
    'site with a query'            => [[['kind' => 'website', 'identifier' => 'github.com?tab=repos', 'seconds' => 10]], 'entries.0.identifier'],
    'site with a fragment'         => [[['kind' => 'website', 'identifier' => 'github.com#top', 'seconds' => 10]], 'entries.0.identifier'],
    'site with a scheme'           => [[['kind' => 'website', 'identifier' => 'https://github.com', 'seconds' => 10]], 'entries.0.identifier'],
    'site with a port'             => [[['kind' => 'website', 'identifier' => 'github.com:8080', 'seconds' => 10]], 'entries.0.identifier'],
    'site with a space'            => [[['kind' => 'website', 'identifier' => 'git hub.com', 'seconds' => 10]], 'entries.0.identifier'],
    'site with credentials'        => [[['kind' => 'website', 'identifier' => 'user@github.com', 'seconds' => 10]], 'entries.0.identifier'],
    'no entries'                   => [[], 'entries'],
    'more than fifty entries'      => [array_map(fn(int $index): array => ['kind' => 'application', 'identifier' => "app-$index", 'seconds' => 1], range(1, 51)), 'entries'],
    'the same entry twice'         => [[['kind' => 'application', 'identifier' => 'steam', 'seconds' => 10], ['kind' => 'application', 'identifier' => 'Steam ', 'seconds' => 20]], 'entries'],
]);

test('the same name as an app and as a site is not a repeated entry', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        appUsageStoreUrl($organization, $session->client_session_id),
        appUsageReport([
            ['kind' => 'application', 'identifier' => 'notion.so', 'seconds' => 10],
            ['kind' => 'website', 'identifier' => 'notion.so', 'seconds' => 20],
        ]),
    )->assertAccepted();

    $organization->run(fn() => expect(AppUsage::query()->count())->toBe(2));
});

test('a captured_at in the wrong format is rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        appUsageStoreUrl($organization, $session->client_session_id),
        appUsageReport([['kind' => 'application', 'identifier' => 'steam', 'seconds' => 10]], '2026-11-10 14:00:00'),
    )->assertUnprocessable()->assertJsonValidationErrors('captured_at');
});

test('an unknown client session id returns 404', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        appUsageStoreUrl($organization, (string) str()->uuid()),
        appUsageReport([['kind' => 'application', 'identifier' => 'steam', 'seconds' => 10]]),
    )->assertNotFound();
});

test('a session belonging to another member of the organization is refused', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $owner        = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($owner)->create());

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        appUsageStoreUrl($organization, $session->client_session_id),
        appUsageReport([['kind' => 'application', 'identifier' => 'steam', 'seconds' => 10]]),
    )->assertForbidden();

    $organization->run(fn() => expect(AppUsage::query()->count())->toBe(0));
});

test('an unauthenticated request is refused', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $this->postJson(
        appUsageStoreUrl($organization, $session->client_session_id),
        appUsageReport([['kind' => 'application', 'identifier' => 'steam', 'seconds' => 10]]),
    )->assertUnauthorized();
});

test('a report for a session still being synced is accepted and stored once the session exists', function (): void {
    Queue::fake();

    $organization    = Organization::factory()->create();
    $member          = activeMemberOf($organization);
    $clientSessionId = (string) str()->uuid();
    $startedAt       = CarbonImmutable::now()->subMinutes(30)->startOfSecond()->toIso8601ZuluString('millisecond');

    $organization->run(fn(): TrackingSubmission => TrackingSubmission::factory()->forSession($clientSessionId)->create([
        'user_id' => $member->id,
        'payload' => [
            'client_session_id' => $clientSessionId,
            'task_id'           => taskReachableBy($organization, $member),
            'started_at'        => $startedAt,
            'status'            => 'running',
            'periods'           => [['started_at' => $startedAt, 'ended_at' => null]],
        ],
    ]));

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        appUsageStoreUrl($organization, $clientSessionId),
        appUsageReport([['kind' => 'website', 'identifier' => 'github.com', 'seconds' => 45]]),
    )->assertAccepted();

    $organization->run(function () use ($organization, $clientSessionId): void {
        expect(AppUsage::query()->count())->toBe(0)
            ->and(TrackingSubmission::query()->where('type', TrackingSubmissionType::AppUsage)->count())->toBe(1);

        new ProcessTrackingSubmissions($organization->id, $clientSessionId)->handle();

        expect(AppUsage::query()->count())->toBe(1)
            ->and(TrackingSubmission::query()->where('status', TrackingSubmissionStatus::Pending)->count())->toBe(0);
    });
});

test('entries that are not a list are refused', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $session      = $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(appUsageStoreUrl($organization, $session->client_session_id), ['captured_at' => '2026-11-10T14:00:00+00:00', 'entries' => 'github.com'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['entries']);
});
