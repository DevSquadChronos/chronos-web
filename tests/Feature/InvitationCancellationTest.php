<?php

declare(strict_types = 1);

use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

test('a user with ManageMembers can cancel a pending invitation', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'invited_by'      => $owner->id,
    ]);

    actingAs($owner)
        ->delete(route('invitations.destroy', ['organization' => $organization->slug, 'invitation' => $invitation->id]))
        ->assertRedirect();

    expect(OrganizationInvitation::query()->find($invitation->id))->toBeNull();
});

test('a user without ManageMembers cannot cancel an invitation', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'invited_by'      => $owner->id,
    ]);

    actingAs($member)
        ->delete(route('invitations.destroy', ['organization' => $organization->slug, 'invitation' => $invitation->id]))
        ->assertForbidden();

    expect(OrganizationInvitation::query()->find($invitation->id))->not->toBeNull();
});

test('an invitation belonging to a different organization cannot be cancelled from this one', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $otherInvitation = OrganizationInvitation::factory()->create();

    actingAs($owner)
        ->delete(route('invitations.destroy', ['organization' => $organization->slug, 'invitation' => $otherInvitation->id]))
        ->assertForbidden();

    expect(OrganizationInvitation::query()->find($otherInvitation->id))->not->toBeNull();
});
