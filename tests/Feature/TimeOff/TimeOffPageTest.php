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
        PtoRequest::factory()->create(['user_id' => $member->id, 'date' => '2026-12-07']);
        PtoRequest::factory()->approved()->create(['user_id' => $member->id, 'date' => '2026-12-14']);
        PtoRequest::factory()->declined()->create(['user_id' => $member->id, 'date' => '2026-12-10']);
        PtoRequest::factory()->cancelled()->create(['user_id' => $member->id, 'date' => '2026-12-11']);
        PtoRequest::factory()->create(['user_id' => $other->id, 'date' => '2026-12-08']);
    });

    actingAs($member)->get(route('timeOff.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('time-off/index')
            ->where('requests.0.date', '2026-12-14')
            ->where('requests.0.status', 'approved')
            ->where('requests.0.canCancel', false)
            ->where('requests.1.status', 'declined')
            ->where('requests.2.date', '2026-12-07')
            ->where('requests.2.canCancel', true)
            ->has('requests', 3));
});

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
