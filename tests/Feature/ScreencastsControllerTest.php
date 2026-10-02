<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/** @param array<string, mixed> $overrides */
function screencastsCaptureFor(Organization $organization, App\Models\User $member, string $capturedAt, array $overrides = []): Screenshot
{
    return $organization->run(function () use ($member, $capturedAt, $overrides): Screenshot {
        $entry = TimeEntry::factory()->forUser($member->id)->lasting(600)->onDay(CarbonImmutable::parse($capturedAt))->create();

        return Screenshot::factory()->create([
            'time_entry_id' => $entry->id,
            'captured_at'   => $capturedAt,
            ...$overrides,
        ]);
    });
}

test('guests are redirected to the login page', function () {
    $organization = Organization::factory()->create();

    get(screencastsUrl($organization))->assertRedirect(route('login'));
});

test('the page defaults to the actor own captures for today', function () {
    $member       = App\Models\User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    $today = CarbonImmutable::now('UTC')->toDateString();

    screencastsCaptureFor($organization, $member, $today . 'T10:00:00Z');

    actingAs($member)
        ->get(screencastsUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('screencasts/index')
            ->where('viewingSelf', true)
            ->where('selectedMemberId', $member->id)
            ->where('view', 'day')
            ->has('captures.data', 1));
});

test('captures are ordered by captured_at descending', function () {
    $member       = App\Models\User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $today        = CarbonImmutable::now('UTC')->toDateString();

    $earlier = screencastsCaptureFor($organization, $member, $today . 'T09:00:00Z');
    $later   = screencastsCaptureFor($organization, $member, $today . 'T15:00:00Z');

    actingAs($member)
        ->get(screencastsUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('captures.data.0.id', $later->id)
            ->where('captures.data.1.id', $earlier->id));
});

test('captures taken at the same moment on two displays are returned together ordered by display', function () {
    $member       = App\Models\User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $today        = CarbonImmutable::now('UTC')->toDateString();

    $second = screencastsCaptureFor($organization, $member, $today . 'T09:00:00Z', ['display_index' => 1]);
    $first  = screencastsCaptureFor($organization, $member, $today . 'T09:00:00Z', ['display_index' => 0]);

    actingAs($member)
        ->get(screencastsUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('captures.data', 2)
            ->where('captures.data.0.id', $first->id)
            ->where('captures.data.0.displayIndex', 0)
            ->where('captures.data.1.id', $second->id)
            ->where('captures.data.1.displayIndex', 1)
            ->where('captures.data.1.capturedAt', fn(string $capturedAt) => str_starts_with($capturedAt, $today . 'T09:00:00')));
});

test('only the signed in member captures are listed by default', function () {
    $member       = App\Models\User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $colleague    = activeMemberOf($organization);
    $today        = CarbonImmutable::now('UTC')->toDateString();

    screencastsCaptureFor($organization, $member, $today . 'T09:00:00Z');
    screencastsCaptureFor($organization, $colleague, $today . 'T09:00:00Z');

    actingAs($member)
        ->get(screencastsUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->has('captures.data', 1));
});

test('view=week resolves a 7 day range', function () {
    $member       = App\Models\User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    actingAs($member)
        ->get(screencastsUrl($organization, ['view' => 'week', 'date' => '2026-09-16']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('view', 'week')
            ->where('rangeStart', '2026-09-14')
            ->where('rangeEnd', '2026-09-20'));
});

test('view=month resolves the full calendar month', function () {
    $member       = App\Models\User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    actingAs($member)
        ->get(screencastsUrl($organization, ['view' => 'month', 'date' => '2026-09-16']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('view', 'month')
            ->where('rangeStart', '2026-09-01')
            ->where('rangeEnd', '2026-09-30'));
});

test('a custom range spanning more than 45 days is rejected', function () {
    $member = App\Models\User::factory()->withOrganization()->create();

    actingAs($member)
        ->get(screencastsUrl($member->currentOrganization, [
            'view'        => 'range',
            'range_start' => '2026-01-01',
            'range_end'   => '2026-03-01',
        ]))
        ->assertSessionHasErrors('range_end');
});

test('a custom range within 45 days is accepted', function () {
    $member = App\Models\User::factory()->withOrganization()->create();

    actingAs($member)
        ->get(screencastsUrl($member->currentOrganization, [
            'view'        => 'range',
            'range_start' => '2026-01-01',
            'range_end'   => '2026-01-20',
        ]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('rangeStart', '2026-01-01')
            ->where('rangeEnd', '2026-01-20'));
});

test('the returned period keeps the calendar days in the member timezone', function (string $timezone) {
    $member       = App\Models\User::factory()->withOrganization()->create(['timezone' => $timezone]);
    $organization = $member->currentOrganization;

    actingAs($member)
        ->get(screencastsUrl($organization, [
            'view'        => 'range',
            'range_start' => '2026-10-01',
            'range_end'   => '2026-10-03',
        ]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('rangeStart', '2026-10-01')
            ->where('rangeEnd', '2026-10-03'));

    actingAs($member)
        ->get(screencastsUrl($organization, ['view' => 'day', 'date' => '2026-10-01']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('rangeStart', '2026-10-01')
            ->where('rangeEnd', '2026-10-01'));
})->with(['Asia/Tokyo', 'Europe/Lisbon', 'America/Sao_Paulo']);

test('the captures of a busy day are split into pages', function () {
    $member       = App\Models\User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $today        = CarbonImmutable::now('UTC')->toDateString();

    $organization->run(function () use ($member, $today) {
        $entry = TimeEntry::factory()->forUser($member->id)->lasting(3600 * 12)->onDay(CarbonImmutable::parse($today))->create();

        foreach (range(0, 60) as $index) {
            Screenshot::factory()->create([
                'time_entry_id' => $entry->id,
                'captured_at'   => CarbonImmutable::parse($today . 'T00:00:00Z')->addMinutes($index * 10),
            ]);
        }
    });

    actingAs($member)
        ->get(screencastsUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('captures.data', 60)
            ->where('captures.total', 61)
            ->where('captures.last_page', 2));

    actingAs($member)
        ->get(screencastsUrl($organization, ['page' => 2]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('captures.data', 1)
            ->where('captures.current_page', 2));
});

test('a member of another organization is refused with a not found response', function () {
    $member   = App\Models\User::factory()->withOrganization()->create();
    $outsider = App\Models\User::factory()->withOrganization()->create();

    actingAs($outsider)
        ->get(screencastsUrl($member->currentOrganization))
        ->assertNotFound();
});

test('tab=low_activity narrows to captures below the fixed activity threshold', function () {
    $member       = App\Models\User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $today        = CarbonImmutable::now('UTC')->toDateString();

    $low = screencastsCaptureFor($organization, $member, $today . 'T09:00:00Z', [
        'keyboard_activity_percent' => 10,
        'mouse_activity_percent'    => 10,
    ]);
    screencastsCaptureFor($organization, $member, $today . 'T10:00:00Z', [
        'keyboard_activity_percent' => 80,
        'mouse_activity_percent'    => 80,
    ]);

    actingAs($member)
        ->get(screencastsUrl($organization, ['tab' => 'low_activity']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('captures.data', 1)
            ->where('captures.data.0.id', $low->id));
});

test('tab=unusual_activity narrows to captures deviating from the range average', function () {
    $member       = App\Models\User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $today        = CarbonImmutable::now('UTC')->toDateString();

    foreach (range(0, 2) as $index) {
        screencastsCaptureFor($organization, $member, $today . "T0{$index}:00:00Z", [
            'keyboard_activity_percent' => 50,
            'mouse_activity_percent'    => 50,
        ]);
    }

    $outlier = screencastsCaptureFor($organization, $member, $today . 'T12:00:00Z', [
        'keyboard_activity_percent' => 100,
        'mouse_activity_percent'    => 100,
    ]);

    actingAs($member)
        ->get(screencastsUrl($organization, ['tab' => 'unusual_activity']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('captures.data', 1)
            ->where('captures.data.0.id', $outlier->id));
});

test('tab=identical narrows to captures sharing a content hash in range', function () {
    $member       = App\Models\User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $today        = CarbonImmutable::now('UTC')->toDateString();

    screencastsCaptureFor($organization, $member, $today . 'T09:00:00Z', ['content_hash' => 'same-hash']);
    screencastsCaptureFor($organization, $member, $today . 'T10:00:00Z', ['content_hash' => 'same-hash']);
    screencastsCaptureFor($organization, $member, $today . 'T11:00:00Z', ['content_hash' => 'different-hash']);

    actingAs($member)
        ->get(screencastsUrl($organization, ['tab' => 'identical']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->has('captures.data', 2));
});

test('filterCounts always reports all four counts regardless of the active tab', function () {
    $member       = App\Models\User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $today        = CarbonImmutable::now('UTC')->toDateString();

    screencastsCaptureFor($organization, $member, $today . 'T09:00:00Z', [
        'keyboard_activity_percent' => 10,
        'mouse_activity_percent'    => 10,
    ]);
    screencastsCaptureFor($organization, $member, $today . 'T10:00:00Z', [
        'keyboard_activity_percent' => 80,
        'mouse_activity_percent'    => 80,
    ]);

    actingAs($member)
        ->get(screencastsUrl($organization, ['tab' => 'low_activity']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('filterCounts.all', 2)
            ->where('filterCounts.lowActivity', 1));
});

test('deleting own captures soft deletes them and removes them from the list', function () {
    $member       = App\Models\User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $today        = CarbonImmutable::now('UTC')->toDateString();

    $capture = screencastsCaptureFor($organization, $member, $today . 'T09:00:00Z');

    actingAs($member)
        ->delete(screencastsDestroyUrl($organization), ['ids' => [$capture->id]])
        ->assertRedirect();

    $organization->run(fn() => expect($capture->fresh()->trashed())->toBeTrue());

    actingAs($member)
        ->get(screencastsUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->has('captures.data', 0));
});

test('deleting with missing ids is rejected', function () {
    $member = App\Models\User::factory()->withOrganization()->create();

    actingAs($member)
        ->delete(screencastsDestroyUrl($member->currentOrganization), [])
        ->assertSessionHasErrors('ids');
});

test('members prop is null for an actor without the view-others permission', function () {
    $member = App\Models\User::factory()->withOrganization(role: App\Support\DefaultOrganizationRoles::MEMBER)->create();

    actingAs($member)
        ->get(screencastsUrl($member->currentOrganization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('members', null));
});

test('requesting another member without the permission is refused with a not found response', function () {
    $owner        = App\Models\User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);
    $colleague    = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);

    actingAs($member)
        ->get(screencastsUrl($organization, ['member' => $colleague->id]))
        ->assertNotFound();
});

test('an owner gets a non-null members list and can view a teammate captures', function () {
    $owner        = App\Models\User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $colleague    = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);
    $today        = CarbonImmutable::now('UTC')->toDateString();

    $theirs = screencastsCaptureFor($organization, $colleague, $today . 'T09:00:00Z');

    actingAs($owner)
        ->get(screencastsUrl($organization, ['member' => $colleague->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('members', fn($members) => $members !== null)
            ->where('viewingSelf', false)
            ->where('selectedMemberId', $colleague->id)
            ->has('captures.data', 1)
            ->where('captures.data.0.id', $theirs->id));
});

test('deleting a teammate captures is forbidden without permission and allowed with it', function () {
    $owner        = App\Models\User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);
    $colleague    = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);
    $today        = CarbonImmutable::now('UTC')->toDateString();

    $capture = screencastsCaptureFor($organization, $colleague, $today . 'T09:00:00Z');

    actingAs($member)
        ->delete(screencastsDestroyUrl($organization), ['ids' => [$capture->id]])
        ->assertForbidden();

    actingAs($owner)
        ->delete(screencastsDestroyUrl($organization), ['ids' => [$capture->id], 'member' => $colleague->id])
        ->assertRedirect();

    $organization->run(fn() => expect($capture->fresh()->trashed())->toBeTrue());
});

test('a mixed authorized and unauthorized delete request leaves the authorized capture untouched', function () {
    $owner        = App\Models\User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);
    $colleague    = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);
    $today        = CarbonImmutable::now('UTC')->toDateString();

    $own    = screencastsCaptureFor($organization, $member, $today . 'T09:00:00Z');
    $theirs = screencastsCaptureFor($organization, $colleague, $today . 'T10:00:00Z');

    actingAs($member)
        ->delete(screencastsDestroyUrl($organization), ['ids' => [$own->id, $theirs->id]])
        ->assertForbidden();

    $organization->run(function () use ($own, $theirs) {
        expect($own->fresh()->trashed())->toBeFalse();
        expect($theirs->fresh()->trashed())->toBeFalse();
    });
});

test('a member can fetch their own capture file', function () {
    Illuminate\Support\Facades\Storage::fake('local');
    Illuminate\Support\Facades\Storage::disk('local')->put('screenshots/example.png', 'fake-bytes');

    $member       = App\Models\User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $today        = CarbonImmutable::now('UTC')->toDateString();

    $capture = screencastsCaptureFor($organization, $member, $today . 'T09:00:00Z', [
        'disk' => 'local',
        'path' => 'screenshots/example.png',
    ]);

    actingAs($member)
        ->get(route('screencasts.show', ['organization' => $organization->slug, 'screenshot' => $capture->id]))
        ->assertOk();
});

test('a member cannot fetch another member capture file without permission', function () {
    $owner        = App\Models\User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);
    $colleague    = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);
    $today        = CarbonImmutable::now('UTC')->toDateString();

    $capture = screencastsCaptureFor($organization, $colleague, $today . 'T09:00:00Z', [
        'disk' => 'local',
        'path' => 'screenshots/example.png',
    ]);

    actingAs($member)
        ->get(route('screencasts.show', ['organization' => $organization->slug, 'screenshot' => $capture->id]))
        ->assertForbidden();
});

test('a member cannot delete another member capture without permission', function () {
    $owner        = App\Models\User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);
    $colleague    = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);
    $today        = CarbonImmutable::now('UTC')->toDateString();

    $capture = screencastsCaptureFor($organization, $colleague, $today . 'T09:00:00Z');

    actingAs($member)
        ->delete(screencastsDestroyUrl($organization), ['ids' => [$capture->id]])
        ->assertForbidden();

    $organization->run(fn() => expect($capture->fresh()->trashed())->toBeFalse());
});

test('deleting captures that belong to another member than the managed one is forbidden', function () {
    $owner        = App\Models\User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);
    $colleague    = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);
    $today        = CarbonImmutable::now('UTC')->toDateString();

    $theirs = screencastsCaptureFor($organization, $colleague, $today . 'T09:00:00Z');

    actingAs($owner)
        ->delete(screencastsDestroyUrl($organization), ['ids' => [$theirs->id], 'member' => $member->id])
        ->assertForbidden();

    $organization->run(fn() => expect($theirs->fresh()->trashed())->toBeFalse());
});
