<?php

declare(strict_types = 1);

use App\Models\PtoRequest;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('the page lists the member\'s own non-cancelled requests, newest first', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $other        = activeMemberOf($organization);

    $organization->run(function () use ($member, $other): void {
        PtoRequest::factory()->partOfDay(3)->create(['user_id' => $member->id, 'date' => '2026-12-07']);
        PtoRequest::factory()->approved()->create(['user_id' => $member->id, 'date' => '2026-12-14']);
        PtoRequest::factory()->declined('Sprint review that morning')->create(['user_id' => $member->id, 'date' => '2026-12-10']);
        PtoRequest::factory()->cancelled()->create(['user_id' => $member->id, 'date' => '2026-12-11']);
        PtoRequest::factory()->create(['user_id' => $other->id, 'date' => '2026-12-08']);
    });

    actingAs($member)->get(route('timeOff.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('time-off/index')
            ->missing('requests')
            ->loadDeferredProps(fn(Assert $reloaded) => $reloaded
                ->where('requests.0.date', '2026-12-14')
                ->where('requests.0.status', 'approved')
                ->where('requests.0.reason', null)
                ->where('requests.0.canCancel', false)
                ->where('requests.1.status', 'declined')
                ->where('requests.1.reason', 'Sprint review that morning')
                ->where('requests.2.date', '2026-12-07')
                ->where('requests.2.partOfDay', true)
                ->where('requests.0.partOfDay', false)
                ->where('requests.2.canCancel', true)
                ->has('requests.2.requestedAt')
                ->has('requests', 3)));
});

test('booked days hold the member\'s pending and approved days from today on', function (): void {
    $this->travelTo(Carbon\CarbonImmutable::parse('2026-12-08 12:00:00'));
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $other        = activeMemberOf($organization);

    $organization->run(function () use ($member, $other): void {
        PtoRequest::factory()->create(['user_id' => $member->id, 'date' => '2026-12-09']);
        PtoRequest::factory()->approved()->create(['user_id' => $member->id, 'date' => '2026-12-10']);
        PtoRequest::factory()->approved()->create(['user_id' => $member->id, 'date' => '2026-12-07']);
        PtoRequest::factory()->declined()->create(['user_id' => $member->id, 'date' => '2026-12-11']);
        PtoRequest::factory()->cancelled()->create(['user_id' => $member->id, 'date' => '2026-12-14']);
        PtoRequest::factory()->create(['user_id' => $other->id, 'date' => '2026-12-15']);
    });

    actingAs($member)->get(route('timeOff.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('bookedDays', [
            ['date' => '2026-12-09', 'status' => 'pending'],
            ['date' => '2026-12-10', 'status' => 'approved'],
        ]));
});

test('the requests count is only sent to members who can approve', function (string $role, ?int $expected): void {
    [$organization, , $requester] = approvalFixture();
    $viewer                       = activeMemberOf($organization, $role);
    $organization->run(fn() => PtoRequest::factory()->create(['user_id' => $requester->id]));

    actingAs($viewer)->get(route('timeOff.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('approvalsCount', $expected));
})->with([
    'manager' => [App\Support\DefaultOrganizationRoles::MANAGER, 1],
    'member'  => [App\Support\DefaultOrganizationRoles::MEMBER, null],
]);

test('the page is forbidden when the organization turned requests off', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $organization->forceFill(['pto_requests_enabled' => false])->save();

    actingAs(activeMemberOf($organization))->get(route('timeOff.index', ['organization' => $organization->slug]))
        ->assertForbidden();
});

test('the shared prop follows the organization toggle', function (bool $enabled): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $organization->forceFill(['pto_requests_enabled' => $enabled])->save();
    $member = activeMemberOf($organization);
    $member->update(['current_organization_id' => $organization->id]);

    actingAs($member)->followingRedirects()->get(companyDashboardUrl($organization))
        ->assertInertia(fn(Assert $page) => $page->where('can.organization.requestTimeOff', $enabled));
})->with([true, false]);

test('a day of time off is 8h on the page whatever the member\'s weekly hours', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $organization->users()->updateExistingPivot($member->id, ['expected_weekly_hours' => 20]);

    actingAs($member)->get(route('timeOff.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('expectedDaySeconds', 8 * 3600));
});

test('the page gets the longest period a request can cover from the server', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)->get(route('timeOff.index', ['organization' => $owner->currentOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('maxPeriodDays', PtoRequest::MAX_PERIOD_DAYS));
});
