<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Role;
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

test('guests are redirected to the login page', function (): void {
    $organization = Organization::factory()->create();

    get(screencastsUrl($organization))->assertRedirect(route('login'));
});

test('the page defaults to the actor own captures for today', function (): void {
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
            ->where('viewerId', $member->id)
            ->where('view', 'day')
            ->has('captures.data', 1));
});

test('captures are ordered by captured_at descending', function (): void {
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

test('captures taken at the same moment on two displays are returned together ordered by display', function (): void {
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

test('only the signed in member captures are listed by default', function (): void {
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

test('view=week resolves a 7 day range', function (): void {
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

test('view=month resolves the full calendar month', function (): void {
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

test('a custom range spanning more than 45 days is rejected', function (): void {
    $member = App\Models\User::factory()->withOrganization()->create();

    actingAs($member)
        ->get(screencastsUrl($member->currentOrganization, [
            'view'        => 'range',
            'range_start' => '2026-01-01',
            'range_end'   => '2026-03-01',
        ]))
        ->assertSessionHasErrors('range_end');
});

test('a custom range within 45 days is accepted', function (): void {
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

test('the returned period keeps the calendar days in the member timezone', function (string $timezone): void {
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

test('the captures of a busy day are split into pages', function (): void {
    $member       = App\Models\User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $today        = CarbonImmutable::now('UTC')->toDateString();

    $organization->run(function () use ($member, $today): void {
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

test('a member of another organization is refused with a not found response', function (): void {
    $member   = App\Models\User::factory()->withOrganization()->create();
    $outsider = App\Models\User::factory()->withOrganization()->create();

    actingAs($outsider)
        ->get(screencastsUrl($member->currentOrganization))
        ->assertNotFound();
});

test('tab=low_activity narrows to captures below the fixed activity threshold', function (): void {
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

test('tab=low_activity pages over the low activity captures only', function (): void {
    $member       = App\Models\User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $member->currentOrganization;

    $organization->run(function () use ($member): void {
        $entry = TimeEntry::factory()->forUser($member->id)->lasting(3600 * 12)->onDay(CarbonImmutable::parse('2026-09-16'))->create();

        Screenshot::factory()
            ->count(61)
            ->sequence(fn($sequence) => ['captured_at' => CarbonImmutable::parse('2026-09-16 08:00:00')->addMinutes($sequence->index)])
            ->create(['time_entry_id' => $entry->id, 'keyboard_activity_percent' => 5, 'mouse_activity_percent' => 5]);

        Screenshot::factory()
            ->count(5)
            ->sequence(fn($sequence) => ['captured_at' => CarbonImmutable::parse('2026-09-16 18:00:00')->addMinutes($sequence->index)])
            ->create(['time_entry_id' => $entry->id, 'keyboard_activity_percent' => 90, 'mouse_activity_percent' => 90]);
    });

    actingAs($member)
        ->get(screencastsUrl($organization, ['view' => 'day', 'date' => '2026-09-16', 'tab' => 'low_activity', 'page' => 2]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('captures.data', 1)
            ->where('captures.total', 61)
            ->where('captures.last_page', 2)
            ->where('filterCounts.all', 66));
});

test('filterCounts always reports both counts regardless of the active tab', function (): void {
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

test('deleting own captures soft deletes them and removes them from the list', function (): void {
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

test('deleting with missing ids is rejected', function (): void {
    $member = App\Models\User::factory()->withOrganization()->create();

    actingAs($member)
        ->delete(screencastsDestroyUrl($member->currentOrganization), [])
        ->assertSessionHasErrors('ids');
});

test('members prop is null for an actor without the view-others permission', function (): void {
    $member = App\Models\User::factory()->withOrganization(role: App\Support\DefaultOrganizationRoles::MEMBER)->create();

    actingAs($member)
        ->get(screencastsUrl($member->currentOrganization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('members', null));
});

test('requesting another member without the permission is refused with a forbidden response', function (): void {
    $owner        = App\Models\User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);
    $colleague    = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);

    actingAs($member)
        ->get(screencastsUrl($organization, ['member' => $colleague->id]))
        ->assertForbidden();
});

test('an owner gets a non-null members list and can view a teammate captures', function (): void {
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

test('deleting a teammate captures is forbidden without permission and allowed with it', function (): void {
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

test('a mixed authorized and unauthorized delete request leaves the authorized capture untouched', function (): void {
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

    $organization->run(function () use ($own, $theirs): void {
        expect($own->fresh()->trashed())->toBeFalse()
            ->and($theirs->fresh()->trashed())->toBeFalse();
    });
});

test('a capture with a stored file gets a temporary preview url', function (): void {
    Illuminate\Support\Facades\Storage::fake('local');
    Illuminate\Support\Facades\Storage::disk('local')->put('screenshots/example.png', 'fake-bytes');

    $member       = App\Models\User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $today        = CarbonImmutable::now('UTC')->toDateString();

    screencastsCaptureFor($organization, $member, $today . 'T09:00:00Z', [
        'disk' => 'local',
        'path' => 'screenshots/example.png',
    ]);
    screencastsCaptureFor($organization, $member, $today . 'T10:00:00Z');

    actingAs($member)
        ->get(screencastsUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('captures.data.1.thumbnailUrl', fn(string $url) => str_contains($url, 'screenshots/example.png?expiration='))
            ->where('captures.data.1.imageUrl', fn(string $url) => str_contains($url, 'screenshots/example.png?expiration='))
            ->where('captures.data.0.thumbnailUrl', null)
            ->where('captures.data.0.imageUrl', null));
});

test('a capture with a thumbnail shows it in the grid and keeps the original for the viewer', function (): void {
    Illuminate\Support\Facades\Storage::fake('local');

    $member       = App\Models\User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    screencastsCaptureFor($organization, $member, CarbonImmutable::now('UTC')->toDateString() . 'T09:00:00Z', [
        'disk'           => 'local',
        'path'           => 'screenshots/example.png',
        'thumbnail_path' => 'screenshots/thumbnails/example.webp',
    ]);

    actingAs($member)
        ->get(screencastsUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('captures.data.0.thumbnailUrl', fn(string $url) => str_contains($url, 'screenshots/thumbnails/example.webp?expiration='))
            ->where('captures.data.0.imageUrl', fn(string $url) => str_contains($url, 'screenshots/example.png?expiration=')));
});

test('the preview urls stay the same across visits so the browser can reuse the cached images', function (): void {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::now('UTC')->setTime(12, 0));

    $member       = App\Models\User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    screencastsCaptureFor($organization, $member, CarbonImmutable::now('UTC')->toDateString() . 'T09:00:00Z', [
        'disk' => 'local',
        'path' => 'screenshots/example.png',
    ]);

    $urlsOf = fn(): array => actingAs($member)->get(screencastsUrl($organization))->inertiaProps('captures.data.0');

    $first = $urlsOf();
    $this->travel(30)->minutes();

    expect(Illuminate\Support\Arr::only($urlsOf(), ['thumbnailUrl', 'imageUrl']))
        ->toBe(Illuminate\Support\Arr::only($first, ['thumbnailUrl', 'imageUrl']));
});

test('a member cannot delete another member capture without permission', function (): void {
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

test('deleting captures that belong to another member than the managed one is forbidden', function (): void {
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

function screencastsAdminWithout(Organization $organization, App\Models\User $user, OrganizationPermission $permission): void
{
    $organization->run(fn() => Role::query()
        ->where('slug', App\Support\DefaultOrganizationRoles::ADMIN)
        ->sole()
        ->rolePermissions()
        ->where('permission', $permission)
        ->delete());

    $user->refresh()->refreshOrganizationPermissions($organization);
}

test('an admin with view team screencasts sees the teammate list and can delete their captures', function (): void {
    $owner        = App\Models\User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::ADMIN);
    $colleague    = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);
    $today        = CarbonImmutable::now('UTC')->toDateString();

    $capture = screencastsCaptureFor($organization, $colleague, $today . 'T09:00:00Z');

    actingAs($admin)
        ->get(screencastsUrl($organization, ['member' => $colleague->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('members', fn($members) => $members !== null)
            ->where('selectedMemberId', $colleague->id)
            ->where('canDeleteForViewedMember', true));

    actingAs($admin)
        ->delete(screencastsDestroyUrl($organization), ['ids' => [$capture->id], 'member' => $colleague->id])
        ->assertRedirect();

    $organization->run(fn() => expect($capture->fresh()->trashed())->toBeTrue());
});

test('without view team screencasts the teammate list is hidden and a teammate page is forbidden', function (): void {
    $owner        = App\Models\User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::ADMIN);
    $colleague    = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);

    screencastsAdminWithout($organization, $admin, OrganizationPermission::ViewTeamScreencasts);

    actingAs($admin)
        ->get(screencastsUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('members', null)
            ->where('viewingSelf', true));

    actingAs($admin)
        ->get(screencastsUrl($organization, ['member' => $colleague->id]))
        ->assertForbidden();
});

test('without view team screencasts a teammate captures cannot be deleted even with manage team time', function (): void {
    $owner        = App\Models\User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::ADMIN);
    $colleague    = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);
    $today        = CarbonImmutable::now('UTC')->toDateString();

    $capture = screencastsCaptureFor($organization, $colleague, $today . 'T09:00:00Z');

    screencastsAdminWithout($organization, $admin, OrganizationPermission::ViewTeamScreencasts);

    actingAs($admin)
        ->delete(screencastsDestroyUrl($organization), ['ids' => [$capture->id], 'member' => $colleague->id])
        ->assertForbidden();

    $organization->run(fn() => expect($capture->fresh()->trashed())->toBeFalse());
});

test('without view team screencasts the actor can still view and delete their own captures', function (): void {
    $owner        = App\Models\User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::ADMIN);
    $today        = CarbonImmutable::now('UTC')->toDateString();

    $own = screencastsCaptureFor($organization, $admin, $today . 'T09:00:00Z');

    screencastsAdminWithout($organization, $admin, OrganizationPermission::ViewTeamScreencasts);

    actingAs($admin)
        ->get(screencastsUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('canDeleteForViewedMember', true)
            ->where('captures.data.0.id', $own->id));

    actingAs($admin)
        ->delete(screencastsDestroyUrl($organization), ['ids' => [$own->id]])
        ->assertRedirect();

    $organization->run(fn() => expect($own->fresh()->trashed())->toBeTrue());
});

test('view team screencasts alone shows the teammate list and their captures but not delete', function (): void {
    $owner        = App\Models\User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::ADMIN);
    $colleague    = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);
    $today        = CarbonImmutable::now('UTC')->toDateString();

    $capture = screencastsCaptureFor($organization, $colleague, $today . 'T09:00:00Z');

    screencastsAdminWithout($organization, $admin, OrganizationPermission::ManageTeamTime);

    actingAs($admin)
        ->get(screencastsUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('members.active', fn($active) => collect($active)->pluck('id')->contains($colleague->id)));

    actingAs($admin)
        ->get(screencastsUrl($organization, ['member' => $colleague->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('selectedMemberId', $colleague->id)
            ->where('captures.data.0.id', $capture->id)
            ->where('canDeleteForViewedMember', false));

    actingAs($admin)
        ->delete(screencastsDestroyUrl($organization), ['ids' => [$capture->id], 'member' => $colleague->id])
        ->assertNotFound();

    $organization->run(fn() => expect($capture->fresh()->trashed())->toBeFalse());
});

test('manage team time alone does not reveal the teammate list', function (): void {
    $owner        = App\Models\User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::ADMIN);
    $colleague    = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);

    screencastsAdminWithout($organization, $admin, OrganizationPermission::ViewTeamScreencasts);

    actingAs($admin)
        ->get(screencastsUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('members', null));

    actingAs($admin)
        ->get(screencastsUrl($organization, ['member' => $colleague->id]))
        ->assertForbidden();
});

function screencastsMembersCanDelete(Organization $organization, bool $allowed): void
{
    $organization->run(fn() => new App\Models\MonitoringSetting()
        ->forceFill([
            'scope_type'                     => App\Enums\MonitoringScope::Organization,
            'scope_id'                       => tenant()->getTenantKey(),
            'members_can_delete_screenshots' => $allowed,
        ])
        ->save());
}

test('a member cannot delete their own captures unless the organization allows it', function (): void {
    $owner        = App\Models\User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);
    $today        = CarbonImmutable::now('UTC')->toDateString();

    $own = screencastsCaptureFor($organization, $member, $today . 'T09:00:00Z');

    actingAs($member)
        ->get(screencastsUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('canDeleteForViewedMember', false));

    actingAs($member)
        ->delete(screencastsDestroyUrl($organization), ['ids' => [$own->id]])
        ->assertForbidden();

    $organization->run(fn() => expect($own->fresh()->trashed())->toBeFalse());

    screencastsMembersCanDelete($organization, true);

    actingAs($member)
        ->get(screencastsUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('canDeleteForViewedMember', true));

    actingAs($member)
        ->delete(screencastsDestroyUrl($organization), ['ids' => [$own->id]])
        ->assertRedirect();

    $organization->run(fn() => expect($own->fresh()->trashed())->toBeTrue());
});

test('the members can delete setting never lets a member delete a teammate capture', function (): void {
    $owner        = App\Models\User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);
    $colleague    = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);
    $today        = CarbonImmutable::now('UTC')->toDateString();

    $theirs = screencastsCaptureFor($organization, $colleague, $today . 'T09:00:00Z');

    screencastsMembersCanDelete($organization, true);

    actingAs($member)
        ->delete(screencastsDestroyUrl($organization), ['ids' => [$theirs->id]])
        ->assertForbidden();

    $organization->run(fn() => expect($theirs->fresh()->trashed())->toBeFalse());
});

test('an admin can delete their own captures even when members are not allowed to', function (): void {
    $owner        = App\Models\User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::ADMIN);
    $today        = CarbonImmutable::now('UTC')->toDateString();

    $own = screencastsCaptureFor($organization, $admin, $today . 'T09:00:00Z');

    screencastsMembersCanDelete($organization, false);

    actingAs($admin)
        ->delete(screencastsDestroyUrl($organization), ['ids' => [$own->id]])
        ->assertRedirect();

    $organization->run(fn() => expect($own->fresh()->trashed())->toBeTrue());
});

test('a manager only sees the teammate captures of projects they are assigned to', function (): void {
    $owner        = App\Models\User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $manager      = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MANAGER);
    $developer    = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);
    $today        = CarbonImmutable::now('UTC')->toDateString();

    $projectA = editTimeProjectFor($organization, $manager);
    $projectB = editTimeProjectFor($organization, $developer, 'Project B');
    attachToProject($organization, $projectA, $developer);

    $visible = $organization->run(function () use ($developer, $projectA, $today): Screenshot {
        $entry = TimeEntry::factory()->forUser($developer->id)->forProject($projectA)->lasting(600)->onDay(CarbonImmutable::parse($today))->create();

        return Screenshot::factory()->create(['time_entry_id' => $entry->id, 'captured_at' => $today . 'T09:00:00Z']);
    });

    $hidden = $organization->run(function () use ($developer, $projectB, $today): Screenshot {
        $entry = TimeEntry::factory()->forUser($developer->id)->forProject($projectB)->lasting(600)->onDay(CarbonImmutable::parse($today))->create();

        return Screenshot::factory()->create(['time_entry_id' => $entry->id, 'captured_at' => $today . 'T10:00:00Z']);
    });

    actingAs($manager)
        ->get(screencastsUrl($organization, ['member' => $developer->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('captures.data', 1)
            ->where('captures.data.0.id', $visible->id)
            ->where('filterCounts.all', 1)
            ->where('canDeleteForViewedMember', true));

    actingAs($manager)
        ->delete(screencastsDestroyUrl($organization), ['ids' => [$hidden->id], 'member' => $developer->id])
        ->assertForbidden();

    $organization->run(fn() => expect($hidden->fresh()->trashed())->toBeFalse());
});

function screencastsTrackedEntry(Organization $organization, App\Models\User $member, string $startedAt, int $trackedSeconds, ?App\Models\Project $project = null): TimeEntry
{
    return $organization->run(fn(): TimeEntry => TimeEntry::factory()
        ->forUser($member->id)
        ->when($project !== null, fn($factory) => $factory->forProject($project))
        ->create([
            'started_at'       => $startedAt,
            'ended_at'         => CarbonImmutable::parse($startedAt)->addSeconds(3600),
            'captured_seconds' => 3600,
            'tracked_seconds'  => $trackedSeconds,
        ]));
}

test('trackedSeconds sums the viewed member tracked time inside the selected day', function (): void {
    $member       = App\Models\User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $member->currentOrganization;
    $colleague    = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);

    screencastsTrackedEntry($organization, $member, '2026-09-16 09:00:00', 1800);
    screencastsTrackedEntry($organization, $member, '2026-09-16 14:00:00', 2400);
    screencastsTrackedEntry($organization, $member, '2026-09-15 23:00:00', 900);
    screencastsTrackedEntry($organization, $member, '2026-09-17 00:00:00', 900);
    screencastsTrackedEntry($organization, $colleague, '2026-09-16 10:00:00', 3000);

    actingAs($member)
        ->get(screencastsUrl($organization, ['view' => 'day', 'date' => '2026-09-16']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('trackedSeconds', 4200)
            ->where('memberName', $member->name));
});

test('trackedSeconds sums the whole week in week view', function (): void {
    $member       = App\Models\User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $member->currentOrganization;

    screencastsTrackedEntry($organization, $member, '2026-09-14 09:00:00', 1000);
    screencastsTrackedEntry($organization, $member, '2026-09-20 09:00:00', 2000);
    screencastsTrackedEntry($organization, $member, '2026-09-21 09:00:00', 4000);

    actingAs($member)
        ->get(screencastsUrl($organization, ['view' => 'week', 'date' => '2026-09-16']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('rangeStart', '2026-09-14')
            ->where('trackedSeconds', 3000));
});

test('trackedSeconds for a manager ignores projects they are not assigned to', function (): void {
    $owner        = App\Models\User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $manager      = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MANAGER);
    $developer    = activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MEMBER);

    $organization->run(fn() => App\Models\User::query()->whereKey([$manager->id, $developer->id])->update(['timezone' => 'UTC']));

    $projectA = editTimeProjectFor($organization, $manager);
    $projectB = editTimeProjectFor($organization, $developer, 'Project B');
    attachToProject($organization, $projectA, $developer);

    screencastsTrackedEntry($organization, $developer, '2026-09-16 09:00:00', 1800, $projectA);
    screencastsTrackedEntry($organization, $developer, '2026-09-16 11:00:00', 2400, $projectB);

    actingAs($manager)
        ->get(screencastsUrl($organization, ['member' => $developer->id, 'view' => 'day', 'date' => '2026-09-16']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('trackedSeconds', 1800)
            ->where('memberName', $developer->name));
});

test('capture rows expose their interval and raw activity counts', function (): void {
    $member       = App\Models\User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $today        = CarbonImmutable::now('UTC')->toDateString();

    screencastsCaptureFor($organization, $member, $today . 'T09:00:00Z', [
        'duration_seconds' => 600,
        'keystrokes'       => 300,
        'mouse_movements'  => 450,
    ]);

    actingAs($member)
        ->get(screencastsUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('captures.data.0.durationSeconds', 600)
            ->where('captures.data.0.keystrokes', 300)
            ->where('captures.data.0.mouseMovements', 450));
});

test('capture rows expose their time entry tracked seconds so the delete preview can cap removal like the delete does', function (): void {
    $member       = App\Models\User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $today        = CarbonImmutable::now('UTC')->toDateString();

    $capture = screencastsCaptureFor($organization, $member, $today . 'T09:00:00Z', ['duration_seconds' => 600]);
    $organization->run(fn() => $capture->timeEntry->update(['tracked_seconds' => 300]));

    actingAs($member)
        ->get(screencastsUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('captures.data.0.durationSeconds', 600)
            ->where('captures.data.0.timeEntryId', $capture->time_entry_id)
            ->where('captures.data.0.timeEntryTrackedSeconds', 300));
});

test('capture rows flag the captures that belong to a running timer', function (): void {
    $member       = App\Models\User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $today        = CarbonImmutable::now('UTC')->toDateString();

    screencastsCaptureFor($organization, $member, $today . 'T09:00:00Z');
    $running = screencastsCaptureFor($organization, $member, $today . 'T10:00:00Z');
    $organization->run(fn() => $running->timeEntry->forceFill(['ended_at' => null, 'captured_seconds' => 0, 'tracked_seconds' => 0])->save());

    actingAs($member)
        ->get(screencastsUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('captures.data.0.timeEntryRunning', true)
            ->where('captures.data.0.timeEntryTrackedSeconds', 0)
            ->where('captures.data.1.timeEntryRunning', false));
});

test('capture rows flag whether their time entry counts toward the period total', function (): void {
    $member       = App\Models\User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $member->currentOrganization;

    $organization->run(function () use ($member): void {
        $overnight = TimeEntry::factory()->forUser($member->id)->create([
            'started_at'       => '2026-09-15T23:50:00Z',
            'ended_at'         => '2026-09-16T00:20:00Z',
            'captured_seconds' => 1800,
            'tracked_seconds'  => 1800,
        ]);
        $daytime = TimeEntry::factory()->forUser($member->id)->create([
            'started_at'       => '2026-09-16T00:00:00Z',
            'ended_at'         => '2026-09-16T01:00:00Z',
            'captured_seconds' => 3600,
            'tracked_seconds'  => 3600,
        ]);

        Screenshot::factory()->create(['time_entry_id' => $overnight->id, 'captured_at' => '2026-09-16T00:10:00Z']);
        Screenshot::factory()->create(['time_entry_id' => $daytime->id, 'captured_at' => '2026-09-16T00:30:00Z']);
    });

    actingAs($member)
        ->get(screencastsUrl($organization, ['view' => 'day', 'date' => '2026-09-16']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('trackedSeconds', 3600)
            ->where('captures.data.0.timeEntryInPeriod', true)
            ->where('captures.data.1.timeEntryInPeriod', false));
});

test('activityPeaks holds the busiest counts per local day in the member timezone', function (): void {
    $member       = App\Models\User::factory()->withOrganization()->create(['timezone' => 'America/Sao_Paulo']);
    $organization = $member->currentOrganization;

    screencastsCaptureFor($organization, $member, '2026-09-16T12:00:00Z', ['keystrokes' => 600, 'mouse_movements' => 100]);
    screencastsCaptureFor($organization, $member, '2026-09-16T15:00:00Z', ['keystrokes' => 200, 'mouse_movements' => 900]);
    screencastsCaptureFor($organization, $member, '2026-09-17T01:00:00Z', ['keystrokes' => 50, 'mouse_movements' => 50]);
    screencastsCaptureFor($organization, $member, '2026-09-17T12:00:00Z', ['keystrokes' => 70, 'mouse_movements' => null]);

    actingAs($member)
        ->get(screencastsUrl($organization, ['view' => 'week', 'date' => '2026-09-16']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('activityPeaks', [
                '2026-09-16' => ['keystrokes' => 600, 'mouseMovements' => 900],
                '2026-09-17' => ['keystrokes' => 70, 'mouseMovements' => null],
            ]));
});

test('activityPeaks split the days at local midnight in a timezone offset by 45 minutes', function (): void {
    $member       = App\Models\User::factory()->withOrganization()->create(['timezone' => 'Asia/Kathmandu']);
    $organization = $member->currentOrganization;

    screencastsCaptureFor($organization, $member, '2026-09-16T18:14:00Z', ['keystrokes' => 100, 'mouse_movements' => 10]);
    screencastsCaptureFor($organization, $member, '2026-09-16T18:16:00Z', ['keystrokes' => 20, 'mouse_movements' => 200]);

    actingAs($member)
        ->get(screencastsUrl($organization, ['view' => 'week', 'date' => '2026-09-16']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('activityPeaks', [
                '2026-09-16' => ['keystrokes' => 100, 'mouseMovements' => 10],
                '2026-09-17' => ['keystrokes' => 20, 'mouseMovements' => 200],
            ]));
});

test('activityPeaks ignore the active tab and the page', function (): void {
    $member       = App\Models\User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $member->currentOrganization;

    $organization->run(function () use ($member): void {
        $entry = TimeEntry::factory()->forUser($member->id)->lasting(600)->onDay(CarbonImmutable::parse('2026-09-16'))->create();

        Screenshot::factory()
            ->count(61)
            ->sequence(fn($sequence) => ['captured_at' => CarbonImmutable::parse('2026-09-16 08:00:00')->addMinutes($sequence->index)])
            ->create(['time_entry_id' => $entry->id, 'keystrokes' => 10, 'mouse_movements' => 10, 'keyboard_activity_percent' => 1, 'mouse_activity_percent' => 1]);

        Screenshot::factory()->create([
            'time_entry_id'             => $entry->id,
            'captured_at'               => '2026-09-16 07:00:00',
            'keystrokes'                => 999,
            'mouse_movements'           => 888,
            'keyboard_activity_percent' => 90,
            'mouse_activity_percent'    => 90,
        ]);
    });

    $expected = ['2026-09-16' => ['keystrokes' => 999, 'mouseMovements' => 888]];

    foreach ([['tab' => 'low_activity'], ['page' => 2], []] as $query) {
        actingAs($member)
            ->get(screencastsUrl($organization, ['view' => 'day', 'date' => '2026-09-16', ...$query]))
            ->assertOk()
            ->assertInertia(fn(Assert $page) => $page->where('activityPeaks', $expected));
    }
});

test('a day whose screencasts carry no counts has no activity peak', function (): void {
    $member       = App\Models\User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $member->currentOrganization;

    screencastsCaptureFor($organization, $member, '2026-09-16T09:00:00Z', ['keystrokes' => null, 'mouse_movements' => null]);

    actingAs($member)
        ->get(screencastsUrl($organization, ['view' => 'day', 'date' => '2026-09-16']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('activityPeaks', []));
});
