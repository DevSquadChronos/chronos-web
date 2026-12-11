<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

test('owner can update, delete, invite, change roles, and remove members', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    expect($owner->can('update', $organization))->toBeTrue()
        ->and($owner->can('delete', $organization))->toBeTrue()
        ->and($owner->can('inviteMember', $organization))->toBeTrue()
        ->and($owner->can('removeMember', $organization))->toBeTrue();
});

test('admin can update and manage members and roles but cannot delete the organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    expect($admin->can('update', $organization))->toBeTrue()
        ->and($admin->can('delete', $organization))->toBeFalse()
        ->and($admin->can('inviteMember', $organization))->toBeTrue()
        ->and($admin->can('removeMember', $organization))->toBeTrue();
});

test('manager can only manage members, not the organization or roles', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    expect($manager->can('update', $organization))->toBeFalse()
        ->and($manager->can('delete', $organization))->toBeFalse()
        ->and($manager->can('inviteMember', $organization))->toBeTrue()
        ->and($manager->can('removeMember', $organization))->toBeTrue();
});

test('member has no management permissions', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    expect($member->can('update', $organization))->toBeFalse()
        ->and($member->can('delete', $organization))->toBeFalse()
        ->and($member->can('inviteMember', $organization))->toBeFalse()
        ->and($member->can('removeMember', $organization))->toBeFalse();
});

test('a non-member has no organization permissions', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $stranger = User::factory()->create();

    expect($stranger->can('update', $organization))->toBeFalse()
        ->and($stranger->can('delete', $organization))->toBeFalse()
        ->and($stranger->can('inviteMember', $organization))->toBeFalse()
        ->and($stranger->can('removeMember', $organization))->toBeFalse();
});

test('a non-owner role granted every remaining permission still cannot delete the organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $role = $organization->run(function () {
        $role = Role::factory()->create(['name' => 'Super Manager', 'slug' => 'super-manager']);

        foreach ([
            OrganizationPermission::ManageOrganization,
            OrganizationPermission::ManageMembers,
            OrganizationPermission::ManageRoles,
            OrganizationPermission::ManageProjects,
        ] as $permission) {
            $role->rolePermissions()->create(['permission' => $permission->value]);
        }

        return $role;
    });

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor($role->slug)]);

    expect($member->can('delete', $organization))->toBeFalse();
});

test('an owner can update the role of a non-owner member', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $membership = App\Models\OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $manager->id)
        ->first();

    expect($owner->can('updateMemberRole', [$organization, $membership]))->toBeTrue();
});

test('a manager without ManageRoles cannot update another member role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $otherMember = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($otherMember, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $membership = App\Models\OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $otherMember->id)
        ->first();

    expect($manager->can('updateMemberRole', [$organization, $membership]))->toBeFalse();
});

test('nobody can update the role of an Owner membership', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    $ownerMembership = App\Models\OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $owner->id)
        ->first();

    expect($admin->can('updateMemberRole', [$organization, $ownerMembership]))->toBeFalse();
});

test('a user with ManageRoles can view an Owner membership detail page', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    $ownerMembership = App\Models\OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $owner->id)
        ->first();

    expect($admin->can('viewMemberDetail', [$organization, $ownerMembership]))->toBeTrue();
});

test('a manager without ManageRoles cannot view a member detail page', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $otherMember = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($otherMember, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $membership = App\Models\OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $otherMember->id)
        ->first();

    expect($manager->can('viewMemberDetail', [$organization, $membership]))->toBeFalse();
});

test('an admin cannot update their own role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    $ownMembership = App\Models\OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $admin->id)
        ->first();

    expect($admin->can('updateMemberRole', [$organization, $ownMembership]))->toBeFalse();
});

test('updateMemberRole is false for a membership belonging to a different organization', function (): void {
    $ownerA        = User::factory()->withOrganization()->create();
    $organizationA = $ownerA->currentOrganization;

    $ownerB        = User::factory()->withOrganization()->create();
    $organizationB = $ownerB->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organizationB->id]);
    $organizationB->users()->attach($manager, ['role_id' => $organizationB->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $membershipInB = App\Models\OrganizationUser::query()
        ->where('organization_id', $organizationB->id)
        ->where('user_id', $manager->id)
        ->first();

    expect($ownerA->can('updateMemberRole', [$organizationA, $membershipInB]))->toBeFalse();
});

test('the dashboards each role can view follow its permissions', function (string $role, bool $team, bool $user): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, $role);

    expect($member->can('viewTeamDashboard', $organization))->toBe($team)
        ->and($member->can('viewUserDashboard', $organization))->toBe($user);
})->with([
    'owner'   => [DefaultOrganizationRoles::OWNER, true, true],
    'admin'   => [DefaultOrganizationRoles::ADMIN, true, true],
    'manager' => [DefaultOrganizationRoles::MANAGER, true, true],
    'member'  => [DefaultOrganizationRoles::MEMBER, false, true],
]);

test('owner, workspace admin and product manager can view company insights, a developer cannot', function (string $role, bool $expected): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, $role);

    expect($member->can('viewCompanyInsights', $organization))->toBe($expected);
})->with([
    'owner'     => [DefaultOrganizationRoles::OWNER, true],
    'admin'     => [DefaultOrganizationRoles::ADMIN, true],
    'manager'   => [DefaultOrganizationRoles::MANAGER, true],
    'developer' => [DefaultOrganizationRoles::MEMBER, false],
]);

test('a non-member can view none of the dashboards', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $stranger     = User::factory()->create();

    expect($stranger->can('viewTeamDashboard', $organization))->toBeFalse()
        ->and($stranger->can('viewUserDashboard', $organization))->toBeFalse();
});

test('owner, admin and manager can view reports', function (string $role): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $user         = activeMemberOf($organization, $role);

    expect($user->can('viewReports', $organization))->toBeTrue();
})->with([
    DefaultOrganizationRoles::OWNER,
    DefaultOrganizationRoles::ADMIN,
    DefaultOrganizationRoles::MANAGER,
]);

test('a member and a non-member cannot view reports', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    expect(activeMemberOf($organization)->can('viewReports', $organization))->toBeFalse()
        ->and(User::factory()->create()->can('viewReports', $organization))->toBeFalse();
});

test('a custom role with view team dashboard can view reports and company insights', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $role = $organization->run(fn() => Role::factory()
        ->withPermissions(OrganizationPermission::ViewTeamDashboard)
        ->create(['name' => 'Analyst', 'slug' => 'analyst']));

    $analyst = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($analyst, ['role_id' => $organization->roleIdFor($role->slug)]);

    expect($analyst->can('viewReports', $organization))->toBeTrue()
        ->and($analyst->can('viewCompanyInsights', $organization))->toBeTrue();
});

test('member deactivation and reactivation refuse a membership the actor may not manage', function (string $ability, string $target): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    $targetUser = match ($target) {
        'own'     => $admin,
        'owner'   => $owner,
        'foreign' => User::factory()->withOrganization()->create(),
    };
    $targetOrganizationId = $target === 'foreign' ? $targetUser->current_organization_id : $organization->id;

    $membership = App\Models\OrganizationUser::query()
        ->where('organization_id', $targetOrganizationId)
        ->where('user_id', $targetUser->id)
        ->firstOrFail();

    expect($admin->can($ability, [$organization, $membership]))->toBeFalse();
})->with(['deactivateMember', 'reactivateMember'])->with(['own', 'owner', 'foreign']);

test('member deactivation and reactivation allow an admin to manage another member', function (string $ability): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member       = activeMemberOf($organization);

    $membership = App\Models\OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $member->id)
        ->firstOrFail();

    expect($admin->can($ability, [$organization, $membership]))->toBeTrue();
})->with(['deactivateMember', 'reactivateMember']);
