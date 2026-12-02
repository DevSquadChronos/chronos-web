<?php

declare(strict_types = 1);

use App\Models\OrganizationUser;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('an owner cannot hand their organization to a member of another organization', function (): void {
    $owner         = User::factory()->withOrganization()->create();
    $organization  = $owner->currentOrganization;
    $otherOwner    = User::factory()->withOrganization()->create();
    $other         = $otherOwner->currentOrganization;
    $outsideMember = activeMemberOf($other);

    actingAs($owner)
        ->put(route('organization.ownership.update', ['organization' => $organization->slug]), [
            'user_id'  => $outsideMember->id,
            'password' => 'password',
        ])
        ->assertSessionHasErrors('user_id');

    expect(OrganizationUser::roleSlugOf($organization, $owner))->toBe(DefaultOrganizationRoles::OWNER)
        ->and(OrganizationUser::roleSlugOf($organization, $outsideMember))->toBeNull()
        ->and(OrganizationUser::roleSlugOf($other, $outsideMember))->toBe(DefaultOrganizationRoles::MEMBER);
});

test('an owner of one organization cannot transfer ownership of another', function (): void {
    $owner      = User::factory()->withOrganization()->create();
    $otherOwner = User::factory()->withOrganization()->create();
    $other      = $otherOwner->currentOrganization;
    $member     = activeMemberOf($other);

    actingAs($owner)
        ->put(route('organization.ownership.update', ['organization' => $other->slug]), [
            'user_id'  => $member->id,
            'password' => 'password',
        ])
        ->assertNotFound();

    expect(OrganizationUser::roleSlugOf($other, $otherOwner))->toBe(DefaultOrganizationRoles::OWNER);
});

test('transfer candidates only include members of the current organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $other        = User::factory()->withOrganization()->create()->currentOrganization;
    activeMemberOf($other);

    actingAs($owner)
        ->get(route('organization.dangerZone', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->has('transferCandidates', 1)
            ->where('transferCandidates.0.id', $member->id));
});
