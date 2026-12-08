<?php

declare(strict_types = 1);

use App\Enums\GitRemoteAction;
use App\Enums\SecurityEventSeverity;
use App\Enums\SuspiciousActivityPattern;
use App\Jobs\RecordGitRemoteEvent;
use App\Models\GitRemoteEvent;
use App\Models\MonitoringSetting;
use App\Models\Organization;
use App\Models\Role;
use App\Models\SuspiciousActivityEvent;
use App\Models\SuspiciousActivityOccurrence;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

function gitRemoteEventsUrl(Organization | string $organization): string
{
    $slug = $organization instanceof Organization ? $organization->slug : $organization;

    return "/api/organizations/{$slug}/git-remote-events";
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function gitRemoteEventPayload(array $overrides = []): array
{
    return [
        'client_event_id' => Str::uuid()->toString(),
        'action'          => 'added',
        'repository_path' => '/Users/ana/Projects/chronos',
        'remote_name'     => 'origin',
        'url'             => 'https://github.com/DevSquadTimeTracker/chronos.git',
        'occurred_at'     => '2026-10-14T10:21:44-03:00',
        ...$overrides,
    ];
}

test('an event is acknowledged and queued on the tracking queue before it is recorded', function (): void {
    Queue::fake();

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $payload      = gitRemoteEventPayload();

    $this->withHeaders(tokenHeaderFor($member))->postJson(gitRemoteEventsUrl($organization), $payload)
        ->assertAccepted();

    $organization->run(fn() => expect(GitRemoteEvent::query()->count())->toBe(0));

    Queue::assertPushedOn('tracking', RecordGitRemoteEvent::class, fn(RecordGitRemoteEvent $job): bool => $job->userId === $member->id
        && $job->clientEventId === $payload['client_event_id']
        && $job->attributes['url'] === $payload['url']);
});

test('an invalid event queues nothing', function (): void {
    Queue::fake();

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->postJson(gitRemoteEventsUrl($organization), gitRemoteEventPayload(['action' => 'renamed']))
        ->assertUnprocessable();

    Queue::assertNotPushed(RecordGitRemoteEvent::class);
});

test('a refused event queues nothing', function (): void {
    Queue::fake();

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(fn() => MonitoringSetting::storeForOrganization(['git_remote_monitoring' => false]));

    $this->withHeaders(tokenHeaderFor($member))->postJson(gitRemoteEventsUrl($organization), gitRemoteEventPayload())
        ->assertForbidden();

    Queue::assertNotPushed(RecordGitRemoteEvent::class);
});

test('an added event is stored for the member and organization', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $payload      = gitRemoteEventPayload();

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(gitRemoteEventsUrl($organization), $payload);

    $response->assertAccepted();
    $response->assertNoContent(202);

    $organization->run(function () use ($member, $organization, $payload): void {
        $event = GitRemoteEvent::query()->sole();

        expect($event->organization_id)->toBe($organization->id)
            ->and($event->user_id)->toBe($member->id)
            ->and($event->client_event_id)->toBe($payload['client_event_id'])
            ->and($event->action)->toBe(GitRemoteAction::Added)
            ->and($event->repository_path)->toBe('/Users/ana/Projects/chronos')
            ->and($event->remote_name)->toBe('origin')
            ->and($event->url)->toBe('https://github.com/DevSquadTimeTracker/chronos.git')
            ->and($event->previous_url)->toBeNull()
            ->and($event->occurred_at->utc()->toIso8601String())->toBe('2026-10-14T13:21:44+00:00');
    });
});

test('a changed event stores the new and the previous url', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->postJson(gitRemoteEventsUrl($organization), gitRemoteEventPayload([
        'action'       => 'changed',
        'url'          => 'git@github.com:personal-account/chronos.git',
        'previous_url' => 'https://github.com/DevSquadTimeTracker/chronos.git',
    ]))->assertAccepted();

    $organization->run(function (): void {
        $event = GitRemoteEvent::query()->sole();

        expect($event->action)->toBe(GitRemoteAction::Changed)
            ->and($event->url)->toBe('git@github.com:personal-account/chronos.git')
            ->and($event->previous_url)->toBe('https://github.com/DevSquadTimeTracker/chronos.git');
    });
});

test('a removed event stores the url the remote had before removal', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        gitRemoteEventsUrl($organization),
        gitRemoteEventPayload(['action' => 'removed', 'remote_name' => 'upstream']),
    )->assertAccepted();

    $organization->run(function (): void {
        $event = GitRemoteEvent::query()->sole();

        expect($event->action)->toBe(GitRemoteAction::Removed)
            ->and($event->remote_name)->toBe('upstream')
            ->and($event->url)->toBe('https://github.com/DevSquadTimeTracker/chronos.git');
    });
});

test('a replayed event is recorded once and keeps the stored values', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $payload      = gitRemoteEventPayload();

    $this->withHeaders(tokenHeaderFor($member))->postJson(gitRemoteEventsUrl($organization), $payload)->assertAccepted();

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        gitRemoteEventsUrl($organization),
        [...$payload, 'remote_name' => 'renamed'],
    );

    $response->assertAccepted();

    $organization->run(fn() => expect(GitRemoteEvent::query()->sole()->remote_name)->toBe('origin'));
});

test('an event delivered late keeps the time it happened', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        gitRemoteEventsUrl($organization),
        gitRemoteEventPayload(['occurred_at' => '2026-09-01T08:00:00+02:00']),
    )->assertAccepted();

    $organization->run(fn() => expect(GitRemoteEvent::query()->sole()->occurred_at->utc()->toIso8601String())->toBe('2026-09-01T06:00:00+00:00'));
});

test('credentials are stripped from the url before it is stored', function (string $reported, string $stored): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        gitRemoteEventsUrl($organization),
        gitRemoteEventPayload(['url' => $reported]),
    );

    $response->assertAccepted();
    expect($response->getContent())->not->toContain('secret');

    $organization->run(fn() => expect(GitRemoteEvent::query()->sole()->url)->toBe($stored));
})->with('git remote urls');

test('credentials are stripped from the previous url before it is stored', function (string $reported, string $stored): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->postJson(gitRemoteEventsUrl($organization), gitRemoteEventPayload([
        'action'       => 'changed',
        'url'          => 'https://gitlab.com/elsewhere/repo.git',
        'previous_url' => $reported,
    ]))->assertAccepted();

    $organization->run(fn() => expect(GitRemoteEvent::query()->sole()->previous_url)->toBe($stored));
})->with('git remote urls');

dataset('git remote urls', [
    'https user and token'      => ['https://user:secret@github.com/org/repo.git', 'https://github.com/org/repo.git'],
    'https bare token'          => ['https://secret@github.com/org/repo.git', 'https://github.com/org/repo.git'],
    'uppercase scheme'          => ['HTTPS://U:secret@GitHub.com/org/repo.git', 'HTTPS://GitHub.com/org/repo.git'],
    'http with port'            => ['http://u:secret@internal.host:8080/repo', 'http://internal.host:8080/repo'],
    'ssh with password'         => ['ssh://git:secret@host:22/org/repo.git', 'ssh://git@host:22/org/repo.git'],
    'git+ssh with password'     => ['git+ssh://git:secret@host/org/repo.git', 'git+ssh://git@host/org/repo.git'],
    'ssh with username only'    => ['ssh://git@host/org/repo.git', 'ssh://git@host/org/repo.git'],
    'scp-like ssh'              => ['git@github.com:org/repo.git', 'git@github.com:org/repo.git'],
    'local path'                => ['/Users/ana/mirrors/repo.git', '/Users/ana/mirrors/repo.git'],
    'file url'                  => ['file:///Users/ana/repo.git', 'file:///Users/ana/repo.git'],
    'at sign in the path'       => ['https://github.com/org/repo@v1.git', 'https://github.com/org/repo@v1.git'],
    'query string is untouched' => ['https://github.com/org/repo.git?ref=main', 'https://github.com/org/repo.git?ref=main'],
]);

test('a validation error never echoes credentials back', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(gitRemoteEventsUrl($organization), gitRemoteEventPayload([
        'action'       => 'changed',
        'url'          => 'https://user:secret@github.com/org/repo.git',
        'previous_url' => 'https://github.com/org/repo.git',
    ]));

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors('previous_url');
    expect($response->getContent())->not->toContain('secret');
});

test('an invalid event is rejected', function (array $overrides): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->postJson(
        gitRemoteEventsUrl($organization),
        gitRemoteEventPayload($overrides),
    );

    $response->assertUnprocessable();

    $organization->run(fn() => expect(GitRemoteEvent::query()->count())->toBe(0));
})->with([
    'missing client event id'      => [['client_event_id' => null]],
    'client event id is not uuid'  => [['client_event_id' => 'abc']],
    'missing action'               => [['action' => null]],
    'unknown action'               => [['action' => 'renamed']],
    'missing repository path'      => [['repository_path' => null]],
    'relative repository path'     => [['repository_path' => 'Projects/chronos']],
    'repository path too long'     => [['repository_path' => '/' . str_repeat('a', 4096)]],
    'missing remote name'          => [['remote_name' => null]],
    'remote name too long'         => [['remote_name' => str_repeat('a', 256)]],
    'missing url'                  => [['url' => null]],
    'url too long'                 => [['url' => 'https://github.com/' . str_repeat('a', 2048)]],
    'changed without previous url' => [['action' => 'changed']],
    'changed with the same url'    => [['action' => 'changed', 'previous_url' => 'https://github.com/DevSquadTimeTracker/chronos.git']],
    'added with a previous url'    => [['previous_url' => 'https://github.com/old/repo.git']],
    'removed with a previous url'  => [['action' => 'removed', 'previous_url' => 'https://github.com/old/repo.git']],
    'previous url too long'        => [['action' => 'changed', 'previous_url' => 'https://github.com/' . str_repeat('a', 2048)]],
    'missing occurred at'          => [['occurred_at' => null]],
    'malformed occurred at'        => [['occurred_at' => '14/10/2026 10:21']],
]);

test('organization and user ids in the body are ignored', function (): void {
    $organization = Organization::factory()->create();
    $other        = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $someoneElse  = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        gitRemoteEventsUrl($organization),
        gitRemoteEventPayload(['organization_id' => $other->id, 'user_id' => $someoneElse->id]),
    )->assertAccepted();

    $organization->run(function () use ($organization, $member): void {
        $event = GitRemoteEvent::query()->sole();

        expect($event->organization_id)->toBe($organization->id)
            ->and($event->user_id)->toBe($member->id);
    });
});

test('an event is refused when the organization disabled git remote monitoring', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(fn() => MonitoringSetting::storeForOrganization(['git_remote_monitoring' => false]));

    $this->withHeaders(tokenHeaderFor($member))->postJson(gitRemoteEventsUrl($organization), gitRemoteEventPayload())
        ->assertForbidden();

    $organization->run(fn() => expect(GitRemoteEvent::query()->count())->toBe(0));
});

test('an event is refused when the member role disables git remote monitoring', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $organization->run(function (): void {
        $role = Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail();

        MonitoringSetting::storeForRole($role, ['git_remote_monitoring' => false]);
    });

    $this->withHeaders(tokenHeaderFor($member))->postJson(gitRemoteEventsUrl($organization), gitRemoteEventPayload())
        ->assertForbidden();
});

test('an event is refused when the member override disables git remote monitoring', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        MonitoringSetting::storeForOrganization(['git_remote_monitoring' => true]);
        MonitoringSetting::storeForUser($member, ['git_remote_monitoring' => false]);
    });

    $this->withHeaders(tokenHeaderFor($member))->postJson(gitRemoteEventsUrl($organization), gitRemoteEventPayload())
        ->assertForbidden();
});

test('a member override enabling git remote monitoring wins over a disabled role', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $organization->run(function () use ($member): void {
        $role = Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail();

        MonitoringSetting::storeForRole($role, ['git_remote_monitoring' => false]);
        MonitoringSetting::storeForUser($member, ['git_remote_monitoring' => true]);
    });

    $this->withHeaders(tokenHeaderFor($member))->postJson(gitRemoteEventsUrl($organization), gitRemoteEventPayload())
        ->assertAccepted();
});

test('disabling usb monitoring does not affect git remote events', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(fn() => MonitoringSetting::storeForOrganization(['usb_monitoring' => false]));

    $this->withHeaders(tokenHeaderFor($member))->postJson(gitRemoteEventsUrl($organization), gitRemoteEventPayload())
        ->assertAccepted();
});

test('a member of another organization is refused', function (): void {
    $organization = Organization::factory()->create();
    $outsider     = activeMemberOf(Organization::factory()->create());

    $this->withHeaders(tokenHeaderFor($outsider))->postJson(gitRemoteEventsUrl($organization), gitRemoteEventPayload())
        ->assertForbidden();

    $organization->run(fn() => expect(GitRemoteEvent::query()->count())->toBe(0));
});

test('a deactivated member is refused', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    $this->withHeaders(tokenHeaderFor($member))->postJson(gitRemoteEventsUrl($organization), gitRemoteEventPayload())
        ->assertForbidden();
});

test('an unauthenticated request is refused', function (): void {
    $organization = Organization::factory()->create();

    $this->postJson(gitRemoteEventsUrl($organization), gitRemoteEventPayload())->assertUnauthorized();
});

test('an unknown organization slug is refused', function (): void {
    $member = activeMemberOf(Organization::factory()->create());

    $this->withHeaders(tokenHeaderFor($member))->postJson(gitRemoteEventsUrl('not-a-real-slug'), gitRemoteEventPayload())
        ->assertNotFound();
});

test('every git remote change is recorded as suspicious activity', function (array $overrides): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $payload      = gitRemoteEventPayload($overrides);

    $this->withHeaders(tokenHeaderFor($member))->postJson(gitRemoteEventsUrl($organization), $payload)->assertAccepted();

    $organization->run(function () use ($member, $payload): void {
        $event = SuspiciousActivityEvent::query()->sole();

        expect($event->pattern)->toBe(SuspiciousActivityPattern::GitRemoteChanged)
            ->and($event->user_id)->toBe($member->id)
            ->and($event->started_at->utc()->toIso8601String())->toBe('2026-10-14T13:21:44+00:00')
            ->and($event->subject)->toBe('origin')
            ->and($event->severity)->toBe(SecurityEventSeverity::Low)
            ->and(SuspiciousActivityOccurrence::query()->sole()->client_event_id)->toBe($payload['client_event_id']);
    });
})->with([
    'added'   => [[]],
    'changed' => [['action' => 'changed', 'previous_url' => 'https://github.com/old/chronos.git']],
    'removed' => [['action' => 'removed']],
]);

test('a replayed git remote change is one suspicious activity event', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $payload      = gitRemoteEventPayload();

    $this->withHeaders(tokenHeaderFor($member))->postJson(gitRemoteEventsUrl($organization), $payload)->assertAccepted();
    $this->withHeaders(tokenHeaderFor($member))->postJson(gitRemoteEventsUrl($organization), $payload)->assertAccepted();

    $organization->run(fn() => expect(SuspiciousActivityEvent::query()->sole()->occurrences)->toBe(1));
});

test('the computer a git remote changed on is kept with its suspicious activity', function (array $overrides, ?string $expected): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $payload      = gitRemoteEventPayload($overrides);

    $this->withHeaders(tokenHeaderFor($member))->postJson(gitRemoteEventsUrl($organization), $payload)->assertAccepted();

    $organization->run(function () use ($payload, $expected): void {
        expect(SuspiciousActivityOccurrence::query()->sole()->computer_name)->toBe($expected)
            ->and(GitRemoteEvent::query()->sole()->url)->toBe($payload['url']);
    });
})->with([
    'reported'     => [['computer_name' => 'ANA-MBP-14'], 'ANA-MBP-14'],
    'not reported' => [[], null],
]);

test('a git remote report with a computer name over 255 characters is rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        gitRemoteEventsUrl($organization),
        gitRemoteEventPayload(['computer_name' => str_repeat('a', 256)]),
    )->assertUnprocessable()->assertJsonValidationErrors('computer_name');
});
