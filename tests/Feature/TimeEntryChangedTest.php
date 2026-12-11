<?php

declare(strict_types = 1);

use App\Enums\QueuePriority;
use App\Enums\TimeEntryAdjustmentAction;
use App\Events\TimeEntryChanged;
use App\Models\Organization;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

/** @return array{Organization, User, User, Project, TimeEntry} */
function changedFixture(): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin  = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $project = editTimeProjectFor($organization, $member);
    $entry   = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    return [$organization, $admin, $member, $project, $entry];
}

function assertChangedDispatchedTo(User $user, Organization $organization, TimeEntryAdjustmentAction $action): void
{
    Event::assertDispatchedTimes(TimeEntryChanged::class, 1);
    Event::assertDispatched(
        TimeEntryChanged::class,
        fn(TimeEntryChanged $event): bool => $event->userId === $user->id
            && $event->organizationSlug === $organization->slug
            && $event->action === $action,
    );
}

function destroyPayloadFor(TimeEntry $entry): array
{
    return [
        'reason'  => 'Duplicate of the 10:42 entry',
        'version' => $entry->updated_at->toIso8601ZuluString('millisecond'),
    ];
}

test('creating an entry for a member notifies that member', function (): void {
    [$organization, $admin, $member, $project] = changedFixture();

    Event::fake([TimeEntryChanged::class]);

    actingAs($admin)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project, ['member' => $member->id]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    assertChangedDispatchedTo($member, $organization, TimeEntryAdjustmentAction::Created);
});

test('updating an entry notifies the entry owner, not the editor', function (): void {
    [$organization, $admin, $member, $project, $entry] = changedFixture();

    Event::fake([TimeEntryChanged::class]);

    actingAs($admin)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, [
            'member'     => $member->id,
            'started_at' => '2026-09-15T09:00:00.000Z',
            'ended_at'   => '2026-09-15T11:00:00.000Z',
        ]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    assertChangedDispatchedTo($member, $organization, TimeEntryAdjustmentAction::Updated);
});

test('deleting an entry notifies the entry owner', function (): void {
    [$organization, $admin, $member, , $entry] = changedFixture();

    Event::fake([TimeEntryChanged::class]);

    actingAs($admin)
        ->delete(
            route('time.entries.destroy', ['organization' => $organization->slug, 'timeEntry' => $entry->id]),
            [...destroyPayloadFor($entry), 'member' => $member->id],
        )
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    assertChangedDispatchedTo($member, $organization, TimeEntryAdjustmentAction::Deleted);
});

test('a member editing their own entry is notified too', function (): void {
    [$organization, , $member, $project, $entry] = changedFixture();

    Event::fake([TimeEntryChanged::class]);

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, [
            'ended_at' => '2026-09-15T10:30:00.000Z',
        ]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    assertChangedDispatchedTo($member, $organization, TimeEntryAdjustmentAction::Updated);
});

test('changing the viewed day or the timezone sends nothing', function (): void {
    [$organization, , $member] = changedFixture();

    Event::fake([TimeEntryChanged::class]);

    actingAs($member)
        ->put(route('time.day.update', ['organization' => $organization->slug]), ['date' => '2026-09-15'])
        ->assertRedirect();

    actingAs($member)
        ->put(route('time.timezone.update', ['organization' => $organization->slug]), ['timezone' => 'America/Sao_Paulo'])
        ->assertRedirect();

    Event::assertNotDispatched(TimeEntryChanged::class);
});

test('a refused edit sends nothing', function (): void {
    [$organization, $admin, $member, $project, $entry] = changedFixture();

    $developer = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    Event::fake([TimeEntryChanged::class]);

    actingAs($admin)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, [
            'member' => $member->id,
            'reason' => '',
        ]))
        ->assertSessionHasErrors('reason');

    actingAs($developer)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, ['member' => $member->id]))
        ->assertNotFound();

    actingAs($developer)
        ->delete(
            route('time.entries.destroy', ['organization' => $organization->slug, 'timeEntry' => $entry->id]),
            [...destroyPayloadFor($entry), 'member' => $member->id],
        )
        ->assertNotFound();

    Event::assertNotDispatched(TimeEntryChanged::class);
});

test('the message goes to the owner private channel and carries only the action and organization', function (): void {
    $event = new TimeEntryChanged(42, 'acme', TimeEntryAdjustmentAction::Updated);

    $channels = $event->broadcastOn();

    expect($event)->toBeInstanceOf(ShouldBroadcast::class)
        ->and($event)->toBeInstanceOf(ShouldDispatchAfterCommit::class)
        ->and($event->broadcastQueue())->toBe('urgent-notification')
        ->and($channels)->toHaveCount(1)
        ->and($channels[0])->toBeInstanceOf(PrivateChannel::class)
        ->and($channels[0]->name)->toBe('private-users.42')
        ->and($event->broadcastAs())->toBe('time-entry.changed')
        ->and($event->broadcastWith())->toBe(['action' => 'updated', 'organization' => 'acme']);
});

test('the broadcast is queued, so the edit never waits on the websocket server', function (): void {
    [$organization, $admin, $member, $project, $entry] = changedFixture();

    Queue::fake();

    actingAs($admin)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, [
            'member'   => $member->id,
            'ended_at' => '2026-09-15T10:30:00.000Z',
        ]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    Queue::assertPushedOn(QueuePriority::UrgentNotification->value, BroadcastEvent::class, fn(BroadcastEvent $job): bool => $job->event instanceof TimeEntryChanged
        && $job->event->userId === $member->id);

    $organization->run(function () use ($entry): void {
        expect(TimeEntry::query()->findOrFail($entry->id)->tracked_seconds)->toBe(5400);
    });
});
