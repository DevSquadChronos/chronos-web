<?php

declare(strict_types = 1);

use App\Enums\TimeEntryAdjustmentAction;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;

use function Pest\Laravel\actingAs;

/** @return array{Organization, User, User, Project, TimeEntry} */
function memberWriteFixture(): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin  = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $project = editTimeProjectFor($organization, $member);
    $entry   = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    return [$organization, $admin, $member, $project, $entry];
}

function latestAdjustmentFor(Organization $organization, TimeEntry $entry): TimeEntryAdjustment
{
    return $organization->run(
        fn() => TimeEntryAdjustment::query()->where('time_entry_id', $entry->id)->latest('id')->firstOrFail()
    );
}

test('an admin edits a member entry, and the change is attributed to the admin', function (): void {
    [$organization, $admin, $member, $project, $entry] = memberWriteFixture();

    actingAs($admin)
        ->put(
            timeEntryUpdateUrl($organization, $entry),
            timeEntryUpdatePayload($project, $entry, [
                'member'     => $member->id,
                'started_at' => '2026-09-15T09:00:00.000Z',
                'ended_at'   => '2026-09-15T11:00:00.000Z',
                'reason'     => 'The tracker stopped early',
            ])
        )
        ->assertRedirect();

    $organization->run(function () use ($entry, $member): void {
        $fresh = TimeEntry::query()->findOrFail($entry->id);

        expect($fresh->tracked_seconds)->toBe(7200)
            ->and($fresh->user_id)->toBe($member->id);
    });

    $adjustment = latestAdjustmentFor($organization, $entry);

    expect($adjustment->user_id)->toBe($admin->id)
        ->and($adjustment->action)->toBe(TimeEntryAdjustmentAction::Updated)
        ->and($adjustment->reason)->toBe('The tracker stopped early');
});

test('the overlap check runs against the member own day, not the viewer one', function (): void {
    [$organization, $admin, $member, $project, $entry] = memberWriteFixture();

    editTimeEntryFor($organization, $member, $project, '2026-09-15T14:00:00Z', '2026-09-15T15:00:00Z');

    actingAs($admin)
        ->put(
            timeEntryUpdateUrl($organization, $entry),
            timeEntryUpdatePayload($project, $entry, [
                'member'     => $member->id,
                'started_at' => '2026-09-15T14:30:00.000Z',
                'ended_at'   => '2026-09-15T14:45:00.000Z',
            ])
        )
        ->assertSessionHasErrors('started_at');
});

test('the overlap message uses the member timezone, not the viewer one', function (): void {
    [$organization, $admin, $member, $project, $entry] = memberWriteFixture();

    $admin->update(['timezone' => 'Asia/Tokyo']);
    $member->update(['timezone' => 'America/Sao_Paulo']);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T14:00:00Z', '2026-09-15T15:00:00Z');

    actingAs($admin)
        ->put(
            timeEntryUpdateUrl($organization, $entry),
            timeEntryUpdatePayload($project, $entry, [
                'member'     => $member->id,
                'started_at' => '2026-09-15T14:30:00.000Z',
                'ended_at'   => '2026-09-15T14:45:00.000Z',
            ])
        )
        ->assertSessionHasErrors(['started_at' => 'Overlaps 11:00 AM – 12:00 PM (Notion: DevSquad)']);
});

test('the overlap message hides a project the manager cannot see', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $member  = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $shared = editTimeProjectFor($organization, $manager, 'Shared Project');
    attachToProject($organization, $shared, $member);

    $private = editTimeProjectFor($organization, $member, 'Private Project');
    editTimeEntryFor($organization, $member, $private, '2026-09-15T10:00:00Z', '2026-09-15T11:00:00Z');

    actingAs($manager)
        ->post(
            timeEntryStoreUrl($organization),
            timeEntryStorePayload($shared, [
                'member'     => $member->id,
                'started_at' => '2026-09-15T10:30:00.000Z',
                'ended_at'   => '2026-09-15T11:30:00.000Z',
            ])
        )
        ->assertSessionHasErrors(['started_at' => 'Overlaps 10:00 AM – 11:00 AM']);

    expect(session('errors')->first('started_at'))->not->toContain('Private Project');
});

test('an admin own entries do not collide with the member day', function (): void {
    [$organization, $admin, $member, $project, $entry] = memberWriteFixture();

    $adminProject = editTimeProjectFor($organization, $admin, 'Admin Project');
    editTimeEntryFor($organization, $admin, $adminProject, '2026-09-15T11:00:00Z', '2026-09-15T12:00:00Z');

    actingAs($admin)
        ->put(
            timeEntryUpdateUrl($organization, $entry),
            timeEntryUpdatePayload($project, $entry, [
                'member'     => $member->id,
                'started_at' => '2026-09-15T11:15:00.000Z',
                'ended_at'   => '2026-09-15T11:45:00.000Z',
            ])
        )
        ->assertSessionHasNoErrors();
});

test('the entry window is bounded by the member timezone', function (): void {
    [$organization, $admin, $member, $project, $entry] = memberWriteFixture();

    $member->update(['timezone' => 'Asia/Tokyo']);

    actingAs($admin)
        ->put(
            timeEntryUpdateUrl($organization, $entry),
            timeEntryUpdatePayload($project, $entry, [
                'member'     => $member->id,
                'date'       => '2026-09-15',
                'started_at' => '2026-09-15T16:00:00.000Z',
                'ended_at'   => '2026-09-15T17:00:00.000Z',
            ])
        )
        ->assertSessionHasErrors('ended_at');
});

test('a developer cannot edit another member entry', function (): void {
    [$organization, , $member, $project, $entry] = memberWriteFixture();

    $developer = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    actingAs($developer)
        ->put(
            timeEntryUpdateUrl($organization, $entry),
            timeEntryUpdatePayload($project, $entry, ['member' => $member->id])
        )
        ->assertNotFound();
});

test('a valid member paired with somebody else entry is refused', function (): void {
    [$organization, $admin, $member, $project] = memberWriteFixture();

    $adminProject = editTimeProjectFor($organization, $admin, 'Admin Project');
    $foreign      = editTimeEntryFor($organization, $admin, $adminProject, '2026-09-15T16:00:00Z', '2026-09-15T17:00:00Z');

    actingAs($admin)
        ->put(
            timeEntryUpdateUrl($organization, $foreign),
            timeEntryUpdatePayload($project, $foreign, ['member' => $member->id])
        )
        ->assertNotFound();
});

test('a deactivated member day refuses writes even with a valid payload', function (): void {
    [$organization, $admin, $member, $project, $entry] = memberWriteFixture();

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    actingAs($admin)
        ->put(
            timeEntryUpdateUrl($organization, $entry),
            timeEntryUpdatePayload($project, $entry, ['member' => $member->id])
        )
        ->assertNotFound();
});

test('the owner time cannot be edited by an admin', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    $project = editTimeProjectFor($organization, $owner);
    $entry   = editTimeEntryFor($organization, $owner, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($admin)
        ->put(
            timeEntryUpdateUrl($organization, $entry),
            timeEntryUpdatePayload($project, $entry, ['member' => $owner->id])
        )
        ->assertNotFound();
});

test('a manager cannot edit an entry logged outside their shared projects', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $member  = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $shared = editTimeProjectFor($organization, $manager, 'Shared Project');
    attachToProject($organization, $shared, $member);

    $private = editTimeProjectFor($organization, $member, 'Private Project');
    $entry   = editTimeEntryFor($organization, $member, $private, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($manager)
        ->put(
            timeEntryUpdateUrl($organization, $entry),
            timeEntryUpdatePayload($private, $entry, ['member' => $member->id])
        )
        ->assertNotFound();
});

test('a stale version is still refused when acting for a member', function (): void {
    [$organization, $admin, $member, $project, $entry] = memberWriteFixture();

    actingAs($admin)
        ->put(
            timeEntryUpdateUrl($organization, $entry),
            timeEntryUpdatePayload($project, $entry, [
                'member'  => $member->id,
                'version' => '2020-01-01T00:00:00.000Z',
            ])
        )
        ->assertSessionHasErrors('version');
});

test('a running entry of a member cannot be edited', function (): void {
    [$organization, $admin, $member, $project] = memberWriteFixture();

    $running = editTimeEntryFor($organization, $member, $project, '2026-09-15T18:00:00Z', null);

    actingAs($admin)
        ->put(
            timeEntryUpdateUrl($organization, $running),
            timeEntryUpdatePayload($project, $running, ['member' => $member->id])
        )
        ->assertSessionHasErrors('ended_at');
});

test('an admin adds an entry that belongs to the member, not to themselves', function (): void {
    [$organization, $admin, $member, $project] = memberWriteFixture();

    actingAs($admin)
        ->post(
            timeEntryStoreUrl($organization),
            timeEntryStorePayload($project, [
                'member' => $member->id,
                'reason' => 'Forgot to start the tracker',
            ])
        )
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $created = $organization->run(
        fn() => TimeEntry::query()->where('started_at', '2026-09-15 13:00:00.000')->firstOrFail()
    );

    expect($created->user_id)->toBe($member->id);

    $adjustment = latestAdjustmentFor($organization, $created);

    expect($adjustment->user_id)->toBe($admin->id)
        ->and($adjustment->action)->toBe(TimeEntryAdjustmentAction::Created);
});

test('an admin cannot add an entry to a project the member is not on', function (): void {
    [$organization, $admin, $member] = memberWriteFixture();

    $foreignProject = editTimeProjectFor($organization, $admin, 'Admin Only Project');

    actingAs($admin)
        ->post(
            timeEntryStoreUrl($organization),
            timeEntryStorePayload($foreignProject, ['member' => $member->id])
        )
        ->assertSessionHasErrors('project_id');
});

test('a manager cannot add an entry outside the projects they share with the member', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $member  = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $shared = editTimeProjectFor($organization, $manager, 'Shared Project');
    attachToProject($organization, $shared, $member);

    $private = editTimeProjectFor($organization, $member, 'Private Project');

    actingAs($manager)
        ->post(
            timeEntryStoreUrl($organization),
            timeEntryStorePayload($private, ['member' => $member->id])
        )
        ->assertSessionHasErrors('project_id');

    actingAs($manager)
        ->post(
            timeEntryStoreUrl($organization),
            timeEntryStorePayload($shared, ['member' => $member->id])
        )
        ->assertSessionHasNoErrors();
});

test('adding for a deactivated member is refused', function (): void {
    [$organization, $admin, $member, $project] = memberWriteFixture();

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    actingAs($admin)
        ->post(
            timeEntryStoreUrl($organization),
            timeEntryStorePayload($project, ['member' => $member->id])
        )
        ->assertNotFound();
});

test('an admin removes a member entry, keeping its screenshots and naming the admin', function (): void {
    [$organization, $admin, $member, $project, $entry] = memberWriteFixture();

    $organization->run(fn() => Screenshot::factory()->forEntry($entry)->create([
        'captured_at' => CarbonImmutable::parse('2026-09-15T09:30:00Z'),
    ]));

    actingAs($admin)
        ->delete(timeEntryUpdateUrl($organization, $entry), [
            'reason'  => 'Logged against the wrong person',
            'version' => $entry->updated_at->toIso8601ZuluString('millisecond'),
            'member'  => $member->id,
        ])
        ->assertRedirect();

    $organization->run(function () use ($entry, $admin): void {
        expect(TimeEntry::query()->find($entry->id))->toBeNull()
            ->and(Screenshot::query()->where('time_entry_id', $entry->id)->count())->toBe(1);

        $adjustment = TimeEntryAdjustment::query()
            ->where('time_entry_id', $entry->id)
            ->latest('id')
            ->firstOrFail();

        expect($adjustment->user_id)->toBe($admin->id)
            ->and($adjustment->action)->toBe(TimeEntryAdjustmentAction::Deleted);
    });
});

test('removing for a deactivated member is refused', function (): void {
    [$organization, $admin, $member, , $entry] = memberWriteFixture();

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    actingAs($admin)
        ->delete(timeEntryUpdateUrl($organization, $entry), [
            'reason'  => 'Should not go through',
            'version' => $entry->updated_at->toIso8601ZuluString('millisecond'),
            'member'  => $member->id,
        ])
        ->assertNotFound();
});
