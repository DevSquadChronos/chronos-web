<?php

declare(strict_types = 1);

use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('shared props expose approve time off for the current organization role', function (string $role, bool $expected): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $viewer       = activeMemberOf($organization, $role);
    $viewer->update(['current_organization_id' => $organization->id]);

    actingAs($viewer)->followingRedirects()->get(companyDashboardUrl($organization))
        ->assertInertia(fn(Assert $page) => $page->where('can.organization.approveTimeOff', $expected));
})->with([
    'owner'   => [DefaultOrganizationRoles::OWNER, true],
    'admin'   => [DefaultOrganizationRoles::ADMIN, true],
    'manager' => [DefaultOrganizationRoles::MANAGER, true],
    'member'  => [DefaultOrganizationRoles::MEMBER, false],
]);
