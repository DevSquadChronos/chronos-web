<?php

declare(strict_types = 1);

use App\Enums\AlertNotificationKind;
use App\Enums\SecurityEventStatus;
use App\Events\AlertNotification;
use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Event::fake([AlertNotification::class]);
});

/** @param array<string, mixed> $overrides */
function reportSuspiciousCommand(Organization $organization, User $member, array $overrides = []): void
{
    test()->withHeaders(tokenHeaderFor($member))->postJson("/api/organizations/{$organization->slug}/suspicious-activity-events", [
        'client_event_id' => Str::uuid()->toString(),
        'pattern'         => 'suspicious_command',
        'occurred_at'     => '2026-11-16T10:00:00+00:00',
        'details'         => ['command' => 'history -c && unset HISTFILE', 'rule' => 'history_tampering', 'shell' => 'zsh'],
        ...$overrides,
    ])->assertAccepted();
}

/** @return array<int, int> */
function alertedRecipientIds(): array
{
    return Event::dispatched(AlertNotification::class)
        ->map(fn(array $arguments): int => $arguments[0]->recipientId)
        ->sort()
        ->values()
        ->all();
}

test('a suspicious command alerts every active admin of the workspace once and never the owner', function (): void {
    $organization = Organization::factory()->create();
    $owner        = activeMemberOf($organization, DefaultOrganizationRoles::OWNER);
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $secondAdmin  = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $deactivatedAdmin = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $organization->users()->updateExistingPivot($deactivatedAdmin->id, ['deactivated_at' => now()]);
    $member = activeMemberOf($organization);

    reportSuspiciousCommand($organization, $member);

    expect(alertedRecipientIds())->toBe(collect([$admin->id, $secondAdmin->id])->sort()->values()->all())
        ->not->toContain($owner->id);
});

test('the alert names the member and the rule and never carries the command', function (): void {
    $organization = Organization::factory()->create();
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member       = activeMemberOf($organization);

    reportSuspiciousCommand($organization, $member);

    $eventId = $organization->run(fn(): int => SuspiciousActivityEvent::query()->sole()->id);

    Event::assertDispatched(AlertNotification::class, function (AlertNotification $alert) use ($organization, $admin, $member, $eventId): bool {
        $payload = $alert->broadcastWith();

        return $alert->recipientId === $admin->id
            && $payload === [
                'id'               => "suspicious-activity-event:{$eventId}:1",
                'kind'             => AlertNotificationKind::SuspiciousCommand->value,
                'title'            => 'Suspicious command detected',
                'body'             => "{$member->name} ran a suspicious command: Shell history cleared or disabled.",
                'organizationSlug' => $organization->slug,
            ]
            && !str_contains(json_encode($payload, JSON_THROW_ON_ERROR), 'HISTFILE');
    });
});

test('an unknown or missing rule falls back to a generic name', function (array $details): void {
    $organization = Organization::factory()->create();
    activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member = activeMemberOf($organization);

    reportSuspiciousCommand($organization, $member, ['details' => $details]);

    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $alert): bool => $alert->body === "{$member->name} ran a suspicious command: Suspicious command.");
})->with([
    'unknown rule' => [['command' => 'rm -rf /tmp/x', 'rule' => 'keylogger']],
    'missing rule' => [['command' => 'rm -rf /tmp/x']],
]);

test('an admin who runs a suspicious command is not alerted about themselves', function (): void {
    $organization = Organization::factory()->create();
    activeMemberOf($organization, DefaultOrganizationRoles::OWNER);
    $admin       = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $secondAdmin = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    reportSuspiciousCommand($organization, $admin);

    expect(alertedRecipientIds())->toBe([$secondAdmin->id]);
});

test('a workspace whose only admin ran the command sends no alert', function (): void {
    $organization = Organization::factory()->create();
    activeMemberOf($organization, DefaultOrganizationRoles::OWNER);
    $admin = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    reportSuspiciousCommand($organization, $admin);

    $organization->run(fn() => expect(SuspiciousActivityEvent::query()->count())->toBe(1));
    Event::assertNotDispatched(AlertNotification::class);
});

test('admins of another workspace are never alerted', function (): void {
    $organization      = Organization::factory()->create();
    $otherOrganization = Organization::factory()->create();
    $admin             = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    activeMemberOf($otherOrganization, DefaultOrganizationRoles::ADMIN);
    $adminElsewhere = activeMemberOf($otherOrganization, DefaultOrganizationRoles::ADMIN);
    $organization->users()->attach($adminElsewhere, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $member = activeMemberOf($organization);

    reportSuspiciousCommand($organization, $member);

    expect(alertedRecipientIds())->toBe([$admin->id]);
});

test('other suspicious activity patterns send no alert', function (): void {
    $organization = Organization::factory()->create();
    activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member = activeMemberOf($organization);

    reportSuspiciousCommand($organization, $member, ['pattern' => 'artificial_activity', 'details' => null]);

    $organization->run(fn() => expect(SuspiciousActivityEvent::query()->count())->toBe(1));
    Event::assertNotDispatched(AlertNotification::class);
});

test('commands joining an open event or replayed send no further alert', function (): void {
    $organization = Organization::factory()->create();
    activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member        = activeMemberOf($organization);
    $clientEventId = Str::uuid()->toString();

    reportSuspiciousCommand($organization, $member, ['client_event_id' => $clientEventId, 'occurred_at' => '2026-11-16T10:00:00+00:00']);
    reportSuspiciousCommand($organization, $member, ['client_event_id' => $clientEventId, 'occurred_at' => '2026-11-16T10:00:00+00:00']);
    reportSuspiciousCommand($organization, $member, ['occurred_at' => '2026-11-16T10:02:00+00:00']);
    reportSuspiciousCommand($organization, $member, ['occurred_at' => '2026-11-16T09:58:00+00:00']);

    $organization->run(fn() => expect(SuspiciousActivityEvent::query()->sole()->occurrences)->toBe(3));
    Event::assertDispatchedTimes(AlertNotification::class, 1);
});

test('a command after the window or a late one opening an earlier event alerts again', function (): void {
    $organization = Organization::factory()->create();
    activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member = activeMemberOf($organization);

    reportSuspiciousCommand($organization, $member, ['occurred_at' => '2026-11-16T10:00:00+00:00']);
    reportSuspiciousCommand($organization, $member, ['occurred_at' => '2026-11-16T10:05:00+00:00']);
    reportSuspiciousCommand($organization, $member, ['occurred_at' => '2026-11-16T08:00:00+00:00']);

    $eventIds = $organization->run(fn(): array => SuspiciousActivityEvent::query()->orderBy('id')->pluck('id')->all());

    expect($eventIds)->toHaveCount(3)
        ->and(Event::dispatched(AlertNotification::class)->map(fn(array $arguments): string => $arguments[0]->id)->all())
        ->toBe(array_map(fn(int $id): string => "suspicious-activity-event:{$id}:1", $eventIds));
});

test('a more severe command that reopens a dismissed event alerts again with a new alert id', function (): void {
    $organization = Organization::factory()->create();
    activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member = activeMemberOf($organization);

    reportSuspiciousCommand($organization, $member);

    $organization->run(fn() => SuspiciousActivityEvent::query()->sole()->forceFill(['status' => SecurityEventStatus::Dismissed])->save());

    reportSuspiciousCommand($organization, $member, [
        'occurred_at' => '2026-11-16T10:02:00+00:00',
        'details'     => ['command' => 'sudo launchctl unload chronos', 'rule' => 'chronos_tampering'],
    ]);

    $eventId = $organization->run(fn(): int => SuspiciousActivityEvent::query()->sole()->id);

    expect(Event::dispatched(AlertNotification::class)->map(fn(array $arguments): string => $arguments[0]->id)->all())
        ->toBe(["suspicious-activity-event:{$eventId}:1", "suspicious-activity-event:{$eventId}:2"]);
});
