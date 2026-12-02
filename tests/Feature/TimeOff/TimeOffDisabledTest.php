<?php

declare(strict_types = 1);

use App\Models\PtoRequest;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('with requests off a member has no way to request time off', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $organization->forceFill(['pto_requests_enabled' => false])->save();
    $member = activeMemberOf($organization);
    $member->update(['current_organization_id' => $organization->id]);

    actingAs($member)->get(route('timeOff.index', ['organization' => $organization->slug]))->assertForbidden();
    actingAs($member)->post(route('timeOff.store', ['organization' => $organization->slug]), ['dates' => ['2026-12-07']])->assertForbidden();
    actingAs($member)->followingRedirects()->get(companyDashboardUrl($organization))
        ->assertInertia(fn(Assert $page) => $page->where('can.organization.requestTimeOff', false));

    expect($organization->run(fn() => PtoRequest::query()->count()))->toBe(0);
});

test('with requests off an approver has no approvals page or tab', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $organization->forceFill(['pto_requests_enabled' => false])->save();

    actingAs($owner)->get(route('timeOff.approvals.index', ['organization' => $organization->slug]))->assertForbidden();
    actingAs($owner)->followingRedirects()->get(companyDashboardUrl($organization))
        ->assertInertia(fn(Assert $page) => $page->where('can.organization.approveTimeOff', false));
});
