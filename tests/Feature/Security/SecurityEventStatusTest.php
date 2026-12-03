<?php

declare(strict_types = 1);

use App\Enums\SecurityEventStatus;
use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;

use function Pest\Laravel\actingAs;

function securityStatusUrl(Organization $organization, SuspiciousActivityEvent $event): string
{
    return route('security.events.update', ['organization' => $organization->slug, 'event' => $event->id]);
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-23 12:00:00', 'UTC'));
});

test('an admin changes the status of an event and gets a confirmation', function (SecurityEventStatus $from, SecurityEventStatus $to, string $toast): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    $event = $organization->run(fn() => SuspiciousActivityEvent::factory()->by($member)->create([
        'status'            => $from,
        'status_changed_by' => $from === SecurityEventStatus::Open ? null : $member->id,
        'status_changed_at' => $from === SecurityEventStatus::Open ? null : now()->subDay(),
    ]));

    actingAs($owner)
        ->from(route('security.index', ['organization' => $organization->slug, 'status' => 'open']))
        ->patch(securityStatusUrl($organization, $event), ['status' => $to->value])
        ->assertRedirect(route('security.index', ['organization' => $organization->slug, 'status' => 'open']))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', $toast);

    $organization->run(function () use ($event, $to, $owner): void {
        $event->refresh();

        expect($event->status)->toBe($to)
            ->and($event->status_changed_by)->toBe($owner->id)
            ->and($event->status_changed_at?->toIso8601String())->toBe('2026-11-23T12:00:00+00:00');
    });
})->with([
    'review'           => [SecurityEventStatus::Open, SecurityEventStatus::Reviewed, 'Event marked as reviewed'],
    'dismiss'          => [SecurityEventStatus::Open, SecurityEventStatus::Dismissed, 'Event dismissed'],
    'reopen reviewed'  => [SecurityEventStatus::Reviewed, SecurityEventStatus::Open, 'Event reopened'],
    'reopen dismissed' => [SecurityEventStatus::Dismissed, SecurityEventStatus::Open, 'Event reopened'],
]);

test('setting the status an event already has changes nothing', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $reviewer     = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    $event = $organization->run(fn() => SuspiciousActivityEvent::factory()->reviewed($reviewer)->create(['status_changed_at' => now()->subDay()]));

    actingAs($owner)
        ->patch(securityStatusUrl($organization, $event), ['status' => 'reviewed'])
        ->assertRedirect();

    $organization->run(function () use ($event, $reviewer): void {
        $event->refresh();

        expect($event->status_changed_by)->toBe($reviewer->id)
            ->and($event->status_changed_at?->toIso8601String())->toBe('2026-11-22T12:00:00+00:00');
    });
});

test('the last status change wins when two admins act on the same event', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $admin->forceFill(['current_organization_id' => $organization->id])->save();

    $event = $organization->run(fn() => SuspiciousActivityEvent::factory()->create());

    actingAs($owner)->patch(securityStatusUrl($organization, $event), ['status' => 'reviewed'])->assertRedirect();
    actingAs($admin)->patch(securityStatusUrl($organization, $event), ['status' => 'dismissed'])->assertRedirect();

    $organization->run(function () use ($event, $admin): void {
        $event->refresh();

        expect($event->status)->toBe(SecurityEventStatus::Dismissed)
            ->and($event->status_changed_by)->toBe($admin->id);
    });
});

test('an unknown status is rejected', function (mixed $status): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $event = $organization->run(fn() => SuspiciousActivityEvent::factory()->create());

    actingAs($owner)
        ->patch(securityStatusUrl($organization, $event), ['status' => $status])
        ->assertSessionHasErrors('status');

    $organization->run(fn() => expect($event->fresh()->status)->toBe(SecurityEventStatus::Open));
})->with([
    'missing' => [null],
    'unknown' => ['resolved'],
]);

test('a member without the view security events permission cannot change a status', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $manager->forceFill(['current_organization_id' => $organization->id])->save();

    $event = $organization->run(fn() => SuspiciousActivityEvent::factory()->create());

    actingAs($manager)
        ->patch(securityStatusUrl($organization, $event), ['status' => 'dismissed'])
        ->assertForbidden();

    $organization->run(fn() => expect($event->fresh()->status)->toBe(SecurityEventStatus::Open));
});

test('nobody can change the status of an event about themselves, owners included', function (string $role): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $actor = $role === DefaultOrganizationRoles::OWNER ? $owner : activeMemberOf($organization, $role);
    $actor->forceFill(['current_organization_id' => $organization->id])->save();

    $event = $organization->run(fn() => SuspiciousActivityEvent::factory()->by($actor)->create());

    actingAs($actor)
        ->patch(securityStatusUrl($organization, $event), ['status' => 'dismissed'])
        ->assertForbidden();

    $organization->run(fn() => expect($event->fresh()->status)->toBe(SecurityEventStatus::Open));
})->with([
    'owner' => [DefaultOrganizationRoles::OWNER],
    'admin' => [DefaultOrganizationRoles::ADMIN],
]);
