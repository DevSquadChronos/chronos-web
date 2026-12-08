<?php

declare(strict_types = 1);

use App\Models\OrganizationAllowedDomain;
use App\Models\OrganizationInvitation;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

function runMoveOrphanedRoleReferencesMigration(): void
{
    (require database_path('migrations/2026_12_08_161150_move_orphaned_role_references_to_member_role.php'))->up();
}

test('pending invitations and allowed domains pointing at a missing role move to the default member role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $orphanedInvitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'role'            => 'deleted-role',
        'invited_by'      => $owner->id,
    ]);

    $orphanedDomain = OrganizationAllowedDomain::factory()->create([
        'organization_id' => $organization->id,
        'default_role'    => 'deleted-role',
        'created_by'      => $owner->id,
    ]);

    runMoveOrphanedRoleReferencesMigration();

    expect($orphanedInvitation->fresh()->role)->toBe(DefaultOrganizationRoles::MEMBER)
        ->and($orphanedDomain->fresh()->default_role)->toBe(DefaultOrganizationRoles::MEMBER);
});

test('invitations and allowed domains pointing at an existing role, and accepted invitations, are left untouched', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::create(['name' => 'Team Lead', 'slug' => Role::generateUniqueSlug('Team Lead')])
    );

    $validInvitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'role'            => $role->slug,
        'invited_by'      => $owner->id,
    ]);

    $acceptedInvitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'role'            => 'deleted-role',
        'invited_by'      => $owner->id,
        'accepted_at'     => now(),
    ]);

    $validDomain = OrganizationAllowedDomain::factory()->create([
        'organization_id' => $organization->id,
        'default_role'    => $role->slug,
        'created_by'      => $owner->id,
    ]);

    runMoveOrphanedRoleReferencesMigration();

    expect($validInvitation->fresh()->role)->toBe($role->slug)
        ->and($acceptedInvitation->fresh()->role)->toBe('deleted-role')
        ->and($validDomain->fresh()->default_role)->toBe($role->slug);
});

test('a role with the same slug in another organization does not keep a reference from being moved', function (): void {
    $ownerA        = User::factory()->withOrganization()->create();
    $organizationA = $ownerA->currentOrganization;

    $ownerB        = User::factory()->withOrganization()->create();
    $organizationB = $ownerB->currentOrganization;

    $organizationB->run(fn() => Role::create(['name' => 'Team Lead', 'slug' => 'team-lead']));

    $invitationA = OrganizationInvitation::factory()->create([
        'organization_id' => $organizationA->id,
        'role'            => 'team-lead',
        'invited_by'      => $ownerA->id,
    ]);

    $domainA = OrganizationAllowedDomain::factory()->create([
        'organization_id' => $organizationA->id,
        'default_role'    => 'team-lead',
        'created_by'      => $ownerA->id,
    ]);

    runMoveOrphanedRoleReferencesMigration();

    expect($invitationA->fresh()->role)->toBe(DefaultOrganizationRoles::MEMBER)
        ->and($domainA->fresh()->default_role)->toBe(DefaultOrganizationRoles::MEMBER);
});
