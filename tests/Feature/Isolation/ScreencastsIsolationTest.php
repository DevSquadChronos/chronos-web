<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

/** @return array{entry: TimeEntry, screenshot: Screenshot} */
function screencastsIsolationCapture(Organization $organization, User $member, int $trackedSeconds, bool $trashed = false): array
{
    return $organization->run(function () use ($member, $trackedSeconds, $trashed): array {
        $entry = TimeEntry::factory()->forUser($member->id)->create([
            'started_at'       => '2026-09-16 09:00:00',
            'ended_at'         => '2026-09-16 10:00:00',
            'captured_seconds' => 3600,
            'tracked_seconds'  => $trackedSeconds,
        ]);

        $screenshot = Screenshot::factory()
            ->when($trashed, fn($factory) => $factory->deleted())
            ->create(['time_entry_id' => $entry->id, 'captured_at' => '2026-09-16 09:30:00']);

        return ['entry' => $entry, 'screenshot' => $screenshot];
    });
}

test('the screencasts page lists and totals only the current organization data', function (): void {
    $member = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $home   = $member->currentOrganization;
    $away   = Organization::factory()->create();

    $away->users()->attach($member, ['role_id' => $away->roleIdFor(App\Support\DefaultOrganizationRoles::MEMBER)]);

    ['screenshot' => $own] = screencastsIsolationCapture($home, $member, 1800);
    screencastsIsolationCapture($away, $member, 3000);

    actingAs($member)
        ->get(screencastsUrl($home, ['view' => 'day', 'date' => '2026-09-16']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('captures.data', 1)
            ->where('captures.data.0.id', $own->id)
            ->where('trackedSeconds', 1800));
});

test('deleting another organization screenshots is rejected and leaves them untouched', function (): void {
    $member   = User::factory()->withOrganization()->create();
    $outsider = User::factory()->withOrganization()->create();
    $away     = $outsider->currentOrganization;

    ['entry' => $entry, 'screenshot' => $foreign] = screencastsIsolationCapture($away, $outsider, 3600);

    actingAs($member)
        ->delete(screencastsDestroyUrl($member->currentOrganization), ['ids' => [$foreign->id]])
        ->assertSessionHasErrors('ids.0');

    $away->run(function () use ($entry, $foreign): void {
        expect($foreign->fresh()->trashed())->toBeFalse()
            ->and($entry->fresh()->tracked_seconds)->toBe(3600);
    });
});

test('restoring another organization trashed screenshots does nothing there', function (): void {
    $member   = User::factory()->withOrganization()->create();
    $outsider = User::factory()->withOrganization()->create();
    $away     = $outsider->currentOrganization;

    ['entry' => $entry, 'screenshot' => $foreign] = screencastsIsolationCapture($away, $outsider, 3000, trashed: true);

    actingAs($member)
        ->post(route('screencasts.restore', ['organization' => $member->currentOrganization->slug]), ['ids' => [$foreign->id]])
        ->assertRedirect();

    $away->run(function () use ($entry, $foreign): void {
        expect(Screenshot::onlyTrashed()->whereKey($foreign->id)->exists())->toBeTrue()
            ->and($entry->fresh()->tracked_seconds)->toBe(3000);
    });
});
