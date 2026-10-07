<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\OrganizationUserPermissionOverride;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

test('an owner can grant an individual permission override', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->patch(route('members.permissions.update', ['organization' => $organization->slug, 'user' => $member->id]), [
            'permission' => OrganizationPermission::ManageMembers->value,
            'granted'    => true,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $override = OrganizationUserPermissionOverride::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $member->id)
        ->where('permission', OrganizationPermission::ManageMembers)
        ->first();

    expect($override)->not->toBeNull()
        ->and($override->granted)->toBeTrue()
        ->and($member->hasOrganizationPermission($organization, OrganizationPermission::ManageMembers))->toBeTrue();
});

test('a view team screencasts override grants it to a member and revokes it from an admin', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    expect($member->hasOrganizationPermission($organization, OrganizationPermission::ViewTeamScreencasts))->toBeFalse()
        ->and($admin->hasOrganizationPermission($organization, OrganizationPermission::ViewTeamScreencasts))->toBeTrue();

    foreach ([[$member, true], [$admin, false]] as [$user, $granted]) {
        actingAs($owner)
            ->patch(route('members.permissions.update', ['organization' => $organization->slug, 'user' => $user->id]), [
                'permission' => OrganizationPermission::ViewTeamScreencasts->value,
                'granted'    => $granted,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
    }

    expect($member->hasOrganizationPermission($organization, OrganizationPermission::ViewTeamScreencasts))->toBeTrue()
        ->and($admin->hasOrganizationPermission($organization, OrganizationPermission::ViewTeamScreencasts))->toBeFalse();
});

test('toggling the same permission twice updates the existing override instead of duplicating it', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $request = [
        'permission' => OrganizationPermission::ManageMembers->value,
    ];

    actingAs($owner)
        ->patch(route('members.permissions.update', ['organization' => $organization->slug, 'user' => $member->id]), [
            ...$request,
            'granted' => true,
        ])
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->patch(route('members.permissions.update', ['organization' => $organization->slug, 'user' => $member->id]), [
            ...$request,
            'granted' => false,
        ])
        ->assertSessionHasNoErrors();

    expect(OrganizationUserPermissionOverride::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $member->id)
        ->where('permission', OrganizationPermission::ManageMembers)
        ->count())->toBe(1);

    expect($member->hasOrganizationPermission($organization, OrganizationPermission::ManageMembers))->toBeFalse();
});

test('a permission override update is rejected without a valid permission value', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->patch(route('members.permissions.update', ['organization' => $organization->slug, 'user' => $member->id]), [
            'permission' => 'not-a-real-permission',
            'granted'    => true,
        ])
        ->assertSessionHasErrors(['permission']);
});

test('a permission override cannot target the Owner', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    actingAs($admin)
        ->patch(route('members.permissions.update', ['organization' => $organization->slug, 'user' => $owner->id]), [
            'permission' => OrganizationPermission::ManageMembers->value,
            'granted'    => false,
        ])
        ->assertForbidden();

    $override = OrganizationUserPermissionOverride::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $owner->id)
        ->where('permission', OrganizationPermission::ManageMembers)
        ->first();

    expect($override)->toBeNull();
});

test('a user without ManageRoles cannot toggle another member permission', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($manager)
        ->patch(route('members.permissions.update', ['organization' => $organization->slug, 'user' => $member->id]), [
            'permission' => OrganizationPermission::ManageMembers->value,
            'granted'    => true,
        ])
        ->assertForbidden();
});
