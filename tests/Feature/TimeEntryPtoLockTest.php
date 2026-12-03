<?php

declare(strict_types = 1);

use App\Actions\TimeEntries\OverwriteOverlappingEntries;
use App\Enums\TimeEntrySource;
use App\Models\Organization;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

const PTO_LOCK_MESSAGE = 'PTO entries are locked. They can\'t be edited or removed.';

function ptoLockDestroyUrl(Organization $organization, TimeEntry $entry): string
{
    return route('time.entries.destroy', ['organization' => $organization->slug, 'timeEntry' => $entry->id]);
}

/** @return array<string, mixed> */
function ptoLockDestroyPayload(TimeEntry $entry, array $overrides = []): array
{
    return [
        'reason'  => 'Booked by mistake',
        'version' => $entry->updated_at->toIso8601ZuluString('millisecond'),
        ...$overrides,
    ];
}

/** @return array{Organization, User, User, Project, TimeEntry} */
function ptoLockFixture(): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin   = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member  = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);
    $project = editTimeProjectFor($organization, $member);

    $pto = $organization->run(fn(): TimeEntry => TimeEntry::factory()->pto()->forUser($member->id)->create([
        'started_at' => '2026-09-15 06:00:00',
        'ended_at'   => '2026-09-15 14:00:00',
    ]));

    return [$organization, $admin, $member, $project, $pto];
}

test('the policy denies updating and deleting a pto entry to its owner and to an admin', function (): void {
    [$organization, $admin, $member, , $pto] = ptoLockFixture();

    $organization->run(function () use ($admin, $member, $pto): void {
        foreach ([$member, $admin] as $user) {
            expect($user->can('update', $pto))->toBeFalse()
                ->and($user->can('delete', $pto))->toBeFalse();
        }
    });
});

test('a member cannot edit their pto entry', function (): void {
    [$organization, , $member, $project, $pto] = ptoLockFixture();

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $pto), timeEntryUpdatePayload($project, $pto, ['started_at' => '2026-09-15T15:00:00.000Z', 'ended_at' => '2026-09-15T16:00:00.000Z']))
        ->assertForbidden();

    $organization->run(fn() => expect($pto->fresh()->source)->toBe(TimeEntrySource::Pto)
        ->and($pto->fresh()->ended_at->toIso8601ZuluString())->toBe('2026-09-15T14:00:00Z'));
});

test('a member cannot remove their pto entry', function (): void {
    [$organization, , $member, , $pto] = ptoLockFixture();

    actingAs($member)
        ->delete(ptoLockDestroyUrl($organization, $pto), ptoLockDestroyPayload($pto))
        ->assertForbidden()
        ->assertInertia(fn(Assert $page) => $page->component('errors/error')->where('message', PTO_LOCK_MESSAGE));

    $organization->run(fn() => expect(TimeEntry::query()->find($pto->id))->not->toBeNull());
});

test('an admin cannot edit or remove the pto entry of a member', function (): void {
    [$organization, $admin, $member, $project, $pto] = ptoLockFixture();

    actingAs($admin)
        ->put(timeEntryUpdateUrl($organization, $pto), timeEntryUpdatePayload($project, $pto, ['member' => $member->id]))
        ->assertForbidden();

    actingAs($admin)
        ->delete(ptoLockDestroyUrl($organization, $pto), ptoLockDestroyPayload($pto, ['member' => $member->id]))
        ->assertForbidden();

    $organization->run(fn() => expect(TimeEntry::query()->find($pto->id))->not->toBeNull());
});

test('the policy explains why a pto entry is locked', function (): void {
    [$organization, , $member, , $pto] = ptoLockFixture();

    $organization->run(function () use ($member, $pto): void {
        expect(Gate::forUser($member)->inspect('update', $pto)->message())->toBe(PTO_LOCK_MESSAGE)
            ->and(Gate::forUser($member)->inspect('delete', $pto)->message())->toBe(PTO_LOCK_MESSAGE);
    });
});

test('a pto entry of someone outside the acting subject stays hidden', function (): void {
    [$organization, , , $project, $pto] = ptoLockFixture();

    $stranger = activeMemberOf($organization);

    actingAs($stranger)
        ->put(timeEntryUpdateUrl($organization, $pto), timeEntryUpdatePayload($project, $pto))
        ->assertNotFound();
});

test('deleting a pto entry of someone outside the acting subject stays hidden', function (): void {
    [$organization, , , , $pto] = ptoLockFixture();

    $stranger = activeMemberOf($organization);

    actingAs($stranger)
        ->delete(ptoLockDestroyUrl($organization, $pto), ptoLockDestroyPayload($pto))
        ->assertNotFound();

    $organization->run(fn() => expect(TimeEntry::query()->find($pto->id))->not->toBeNull());
});

test('a manual entry can be added inside a pto entry without touching it', function (): void {
    [$organization, , $member, $project, $pto] = ptoLockFixture();

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project, [
            'started_at' => '2026-09-15T09:00:00.000Z',
            'ended_at'   => '2026-09-15T10:00:00.000Z',
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(fn() => expect(TimeEntry::query()->where('user_id', $member->id)->count())->toBe(2)
        ->and($pto->fresh()->started_at->toIso8601ZuluString())->toBe('2026-09-15T06:00:00Z')
        ->and($pto->fresh()->ended_at->toIso8601ZuluString())->toBe('2026-09-15T14:00:00Z'));
});

test('an overwriting manual entry inside a pto entry leaves the pto entry whole', function (): void {
    [$organization, , $member, $project, $pto] = ptoLockFixture();

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project, [
            'started_at' => '2026-09-15T09:00:00.000Z',
            'ended_at'   => '2026-09-15T10:00:00.000Z',
            'overwrite'  => true,
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(fn() => expect(TimeEntry::query()->where('user_id', $member->id)->count())->toBe(2)
        ->and($pto->fresh()->started_at->toIso8601ZuluString())->toBe('2026-09-15T06:00:00Z')
        ->and($pto->fresh()->ended_at->toIso8601ZuluString())->toBe('2026-09-15T14:00:00Z'));
});

test('an edited entry can be moved into a pto entry', function (): void {
    [$organization, , $member, $project] = ptoLockFixture();

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T15:00:00Z', '2026-09-15T16:00:00Z');

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, [
            'started_at' => '2026-09-15T09:00:00.000Z',
            'ended_at'   => '2026-09-15T10:00:00.000Z',
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(fn() => expect($entry->fresh()->started_at->toIso8601ZuluString())->toBe('2026-09-15T09:00:00Z'));
});

test('a manual entry spanning a pto entry and a worked entry still collides with the worked entry', function (): void {
    [$organization, , $member, $project] = ptoLockFixture();

    editTimeEntryFor($organization, $member, $project, '2026-09-15T15:00:00Z', '2026-09-15T16:00:00Z');

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project, [
            'started_at' => '2026-09-15T09:00:00.000Z',
            'ended_at'   => '2026-09-15T15:30:00.000Z',
        ]))
        ->assertSessionHasErrors('started_at');
});

test('the overwrite routine leaves a pto entry untouched', function (): void {
    [$organization, , $member, , $pto] = ptoLockFixture();

    $organization->run(function () use ($member, $pto): void {
        app(OverwriteOverlappingEntries::class)->handle(
            $member,
            $member,
            CarbonImmutable::parse('2026-09-15T09:00:00Z'),
            CarbonImmutable::parse('2026-09-15T10:00:00Z'),
            'Client call',
        );

        expect(TimeEntry::query()->count())->toBe(1)
            ->and($pto->fresh()->started_at->toIso8601ZuluString())->toBe('2026-09-15T06:00:00Z')
            ->and($pto->fresh()->ended_at->toIso8601ZuluString())->toBe('2026-09-15T14:00:00Z');
    });
});
