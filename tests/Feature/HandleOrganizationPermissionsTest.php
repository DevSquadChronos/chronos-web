<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;

test('organizationRole returns the owner tenant role for an owner', function (): void {
    $owner = User::factory()->withOrganization()->create();

    $role = $owner->organizationRole($owner->currentOrganization);

    expect($role)->toBeInstanceOf(Role::class)
        ->and($role->slug)->toBe(DefaultOrganizationRoles::OWNER);
});

test('organizationRole returns the tenant role for a non-owner member', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $role = $member->organizationRole($organization);

    expect($role)->toBeInstanceOf(Role::class)
        ->and($role->label())->toBe('Product Manager');
});

test('organizationRole returns null for a non-member', function (): void {
    $organization = Organization::factory()->create();
    $stranger     = User::factory()->create();

    expect($stranger->organizationRole($organization))->toBeNull();
});

test('hasOrganizationPermission checks the mapped permissions for the member role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    expect($manager->hasOrganizationPermission($organization, OrganizationPermission::ManageMembers))->toBeTrue()
        ->and($manager->hasOrganizationPermission($organization, OrganizationPermission::ManageRoles))->toBeFalse();
});

test('hasOrganizationPermission is false for a non-member', function (): void {
    $organization = Organization::factory()->create();
    $stranger     = User::factory()->create();

    expect($stranger->hasOrganizationPermission($organization, OrganizationPermission::ManageMembers))->toBeFalse();
});

test('organizationRole memoizes the resolved role and issues no repeat queries', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $queryCount = 0;
    DB::listen(function () use (&$queryCount): void {
        $queryCount++;
    });

    $first = $manager->organizationRole($organization);

    expect($queryCount)->toBeGreaterThan(0);

    $queryCount = 0;
    $second     = $manager->organizationRole($organization);

    expect($queryCount)->toBe(0)
        ->and($second)->toBe($first);
});

test('refreshOrganizationPermissions clears the memoized role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $manager->organizationRole($organization);

    $queryCount = 0;
    DB::listen(function () use (&$queryCount): void {
        $queryCount++;
    });

    $manager->refreshOrganizationPermissions($organization);

    $role = $manager->organizationRole($organization);

    expect($queryCount)->toBeGreaterThan(0)
        ->and($role->label())->toBe('Product Manager');
});

test('refreshOrganizationPermissions clears the memoized ownership and role slug', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    expect($owner->isOwnerOf($organization))->toBeTrue()
        ->and($owner->organizationRoleSlug($organization))->toBe(DefaultOrganizationRoles::OWNER);

    $organization->users()->updateExistingPivot($owner, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);
    $owner->refreshOrganizationPermissions($organization);

    expect($owner->isOwnerOf($organization))->toBeFalse()
        ->and($owner->organizationRoleSlug($organization))->toBe(DefaultOrganizationRoles::MANAGER);
});

test('isOwnerOf still reflects the owner pivot role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    expect($owner->isOwnerOf($organization))->toBeTrue()
        ->and($member->isOwnerOf($organization))->toBeFalse();
});

test('organizationRole resolves the correct role when a user belongs to two organizations', function (): void {
    $ownerA        = User::factory()->withOrganization()->create();
    $organizationA = $ownerA->currentOrganization;

    $ownerB        = User::factory()->withOrganization()->create();
    $organizationB = $ownerB->currentOrganization;

    $user = User::factory()->create();
    $organizationA->users()->attach($user, ['role_id' => $organizationA->roleIdFor(DefaultOrganizationRoles::MANAGER)]);
    $organizationB->users()->attach($user, ['role_id' => $organizationB->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    $roleInA = $user->organizationRole($organizationA);
    $roleInB = $user->organizationRole($organizationB);

    expect($roleInA->label())->toBe('Product Manager')
        ->and($roleInB->label())->toBe('Workspace Admin')
        ->and($roleInA->hasPermission(OrganizationPermission::ManageOrganization))->toBeFalse()
        ->and($roleInB->hasPermission(OrganizationPermission::ManageOrganization))->toBeTrue();
});

test('organizationRole returns null when the pivot points at a role of another organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $other        = User::factory()->withOrganization()->create()->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $other->roleIdFor(DefaultOrganizationRoles::OWNER)]);

    expect($member->organizationRole($organization))->toBeNull()
        ->and($member->hasOrganizationPermission($organization, OrganizationPermission::ManageMembers))->toBeFalse();
});

test('a member has the permissions of their role plus the user dashboard fallback', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $role = $organization->run(fn(): Role => Role::factory()->withPermissions(OrganizationPermission::ManageProjects)->create());

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $role->id]);

    foreach (OrganizationPermission::cases() as $permission) {
        expect($member->hasOrganizationPermission($organization, $permission))
            ->toBe(in_array($permission, [OrganizationPermission::ManageProjects, OrganizationPermission::ViewUserDashboard], true));
    }
});

test('an owner holds view team screencasts', function (): void {
    $owner = User::factory()->withOrganization()->create();

    expect($owner->hasOrganizationPermission($owner->currentOrganization, OrganizationPermission::ViewTeamScreencasts))->toBeTrue();
});

test('a member without the admin dashboard keeps the user dashboard even when it is revoked', function (string $role): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, $role);

    overrideOrganizationPermission($organization, $member, OrganizationPermission::ViewUserDashboard, granted: false);

    expect($member->hasOrganizationPermission($organization, OrganizationPermission::ViewUserDashboard))->toBeTrue();
})->with([
    'manager' => DefaultOrganizationRoles::MANAGER,
    'member'  => DefaultOrganizationRoles::MEMBER,
]);

test('a custom role created without any dashboard still opens the user dashboard', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $role = $organization->run(fn() => Role::factory()->create(['name' => 'Reviewer', 'slug' => 'reviewer']));

    $member = User::factory()->create();
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor($role->slug)]);

    expect($member->hasOrganizationPermission($organization, OrganizationPermission::ViewUserDashboard))->toBeTrue();
});

test('a workspace admin can give up the user dashboard while they keep the admin one', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    overrideOrganizationPermission($organization, $admin, OrganizationPermission::ViewUserDashboard, granted: false);

    expect($admin->hasOrganizationPermission($organization, OrganizationPermission::ViewUserDashboard))->toBeFalse()
        ->and($admin->hasOrganizationPermission($organization, OrganizationPermission::ViewAdminDashboard))->toBeTrue();
});

test('a workspace admin who loses the admin dashboard falls back to the user dashboard', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    overrideOrganizationPermission($organization, $admin, OrganizationPermission::ViewAdminDashboard, granted: false);
    overrideOrganizationPermission($organization, $admin, OrganizationPermission::ViewUserDashboard, granted: false);

    expect($admin->hasOrganizationPermission($organization, OrganizationPermission::ViewUserDashboard))->toBeTrue()
        ->and($admin->hasOrganizationPermission($organization, OrganizationPermission::ViewAdminDashboard))->toBeFalse();
});

test('a non-member is not given the user dashboard', function (): void {
    $owner    = User::factory()->withOrganization()->create();
    $stranger = User::factory()->create();

    expect($stranger->hasOrganizationPermission($owner->currentOrganization, OrganizationPermission::ViewUserDashboard))->toBeFalse();
});

test('a manager granted the admin dashboard keeps only the admin dashboard', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);

    overrideOrganizationPermission($organization, $manager, OrganizationPermission::ViewAdminDashboard, granted: true);

    expect($manager->hasOrganizationPermission($organization, OrganizationPermission::ViewAdminDashboard))->toBeTrue()
        ->and($manager->hasOrganizationPermission($organization, OrganizationPermission::ViewTeamDashboard))->toBeFalse()
        ->and($manager->hasOrganizationPermission($organization, OrganizationPermission::ViewUserDashboard))->toBeFalse();
});

test('two custom roles with the same permissions are peers, so neither outranks the other', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    [$first, $second] = $organization->run(fn(): array => [
        Role::factory()->withPermissions(OrganizationPermission::ManageMembers, OrganizationPermission::DeactivateMembers)->create(['name' => 'Lead A', 'slug' => 'lead-a']),
        Role::factory()->withPermissions(OrganizationPermission::ManageMembers, OrganizationPermission::DeactivateMembers)->create(['name' => 'Lead B', 'slug' => 'lead-b']),
    ]);

    $memberWithFirst = User::factory()->create();
    $organization->users()->attach($memberWithFirst, ['role_id' => $first->id]);

    $memberWithSecond = User::factory()->create();
    $organization->users()->attach($memberWithSecond, ['role_id' => $second->id]);

    expect($memberWithFirst->outranksRole($organization, $second->fresh('rolePermissions')))->toBeFalse()
        ->and($memberWithSecond->outranksRole($organization, $first->fresh('rolePermissions')))->toBeFalse();
});

test('a custom role outranks a role whose permissions are a strict subset of its own', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    [$lead, $helper] = $organization->run(fn(): array => [
        Role::factory()->withPermissions(OrganizationPermission::ManageMembers, OrganizationPermission::DeactivateMembers)->create(['name' => 'Lead', 'slug' => 'lead']),
        Role::factory()->withPermissions(OrganizationPermission::ManageMembers)->create(['name' => 'Helper', 'slug' => 'helper']),
    ]);

    $leadMember = User::factory()->create();
    $organization->users()->attach($leadMember, ['role_id' => $lead->id]);

    $helperMember = User::factory()->create();
    $organization->users()->attach($helperMember, ['role_id' => $helper->id]);

    expect($leadMember->outranksRole($organization, $helper->fresh('rolePermissions')))->toBeTrue()
        ->and($helperMember->outranksRole($organization, $lead->fresh('rolePermissions')))->toBeFalse();
});

test('nobody outranks the owner role, not even a workspace admin', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    expect($admin->outranksRole($organization, $owner->organizationRole($organization)))->toBeFalse();
});

test('a workspace admin granted the user and team dashboards still only gets the admin dashboard', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    overrideOrganizationPermission($organization, $admin, OrganizationPermission::ViewUserDashboard, granted: true);
    overrideOrganizationPermission($organization, $admin, OrganizationPermission::ViewTeamDashboard, granted: true);

    expect($admin->hasOrganizationPermission($organization, OrganizationPermission::ViewAdminDashboard))->toBeTrue()
        ->and($admin->hasOrganizationPermission($organization, OrganizationPermission::ViewTeamDashboard))->toBeFalse()
        ->and($admin->hasOrganizationPermission($organization, OrganizationPermission::ViewUserDashboard))->toBeFalse();
});
