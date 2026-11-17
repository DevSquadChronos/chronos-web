<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;
use App\Models\SuspiciousActivityOccurrence;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-13 12:00:00', 'UTC'));
});

/**
 * A suspicious activity event for a person, with its first trigger.
 */
function securityEvent(Organization $organization, User $user, string $state, string $startedAt, int $occurrences = 1): SuspiciousActivityEvent
{
    return $organization->run(function () use ($user, $state, $startedAt, $occurrences): SuspiciousActivityEvent {
        $event = SuspiciousActivityEvent::factory()
            ->by($user)
            ->{$state}()
            ->at(CarbonImmutable::parse($startedAt, 'UTC'))
            ->create(['occurrences' => $occurrences]);

        SuspiciousActivityOccurrence::factory()->create(['suspicious_activity_event_id' => $event]);

        return $event;
    });
}

test('an external device connected today is the first item, as a sentence with the person name', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $robert       = tap(activeMemberOf($organization))->update(['name' => 'Robert Grey']);
    $audrey       = tap(activeMemberOf($organization))->update(['name' => 'Audrey Linn']);

    securityEvent($organization, $audrey, 'suspiciousCommand', '2026-11-10 09:00:00');
    $connection = securityEvent($organization, $robert, 'externalDevice', '2026-11-13 10:30:00');

    $first = companyDashboardSlot($owner, 'securityItems')['data'][0];

    expect($first)->toMatchArray([
        'id'          => $connection->id,
        'userId'      => $robert->id,
        'name'        => 'Robert Grey',
        'pattern'     => 'external_device',
        'action'      => 'connected an external device',
        'startedAt'   => '2026-11-13T10:30:00Z',
        'occurrences' => 1,
    ]);
});

test('every pattern reads as its own sentence', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    securityEvent($organization, $member, 'externalDevice', '2026-11-12 09:00:00');
    securityEvent($organization, $member, 'suspiciousCommand', '2026-11-11 09:00:00');
    securityEvent($organization, $member, 'artificialActivity', '2026-11-10 09:00:00');
    securityEvent($organization, $member, 'gitRemoteChanged', '2026-11-09 09:00:00');

    $actions = collect(companyDashboardSlot($owner, 'securityItems')['data'])->pluck('action', 'pattern')->all();

    expect($actions)->toBe([
        'external_device'     => 'connected an external device',
        'suspicious_command'  => 'used a suspicious command',
        'artificial_activity' => 'had artificial activity detected',
        'git_remote_changed'  => 'changed a git remote',
    ]);
});

test('items are listed newest first, and events that started together keep a stable order', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    $oldest      = securityEvent($organization, $member, 'externalDevice', '2026-11-02 09:00:00');
    $sameMoment  = securityEvent($organization, $member, 'suspiciousCommand', '2026-11-12 09:00:00');
    $sameMoment2 = securityEvent($organization, $member, 'gitRemoteChanged', '2026-11-12 09:00:00');
    $newest      = securityEvent($organization, $member, 'artificialActivity', '2026-11-13 08:00:00');

    $ids = collect(companyDashboardSlot($owner, 'securityItems')['data'])->pluck('id')->all();

    expect($ids)->toBe([$newest->id, $sameMoment2->id, $sameMoment->id, $oldest->id]);
});

test('an event that merged repeated triggers is one item with its trigger count', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    $event = securityEvent($organization, $member, 'suspiciousCommand', '2026-11-12 09:00:00', occurrences: 4);

    $organization->run(fn() => SuspiciousActivityOccurrence::factory()->count(3)->create(['suspicious_activity_event_id' => $event]));

    $items = companyDashboardSlot($owner, 'securityItems');

    expect($items['data'])->toHaveCount(1)
        ->and($items['data'][0]['occurrences'])->toBe(4);
});

test('a period without events lists no items', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    securityEvent($organization, activeMemberOf($organization), 'externalDevice', '2026-10-20 09:00:00');

    $items = companyDashboardSlot($owner, 'securityItems');

    expect($items['data'])->toBe([])
        ->and($items['total'])->toBe(0);
});
