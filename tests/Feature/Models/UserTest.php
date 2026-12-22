<?php

declare(strict_types = 1);

use App\Enums\Can;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

test('a user is a member of an organization while their membership is active', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    expect($member->isMemberOf($organization))->toBeTrue();
});

test('a user is not a member of an organization that deactivated them', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    expect($member->isMemberOf($organization))->toBeFalse();
});

test('the first active organization skips one that deactivated the user, even when its name sorts first', function (): void {
    $acme   = Organization::factory()->create(['name' => 'Acme']);
    $zenith = Organization::factory()->create(['name' => 'Zenith']);

    $member = activeMemberOf($acme);
    $zenith->users()->attach($member, ['role_id' => $zenith->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $acme->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    expect($member->firstActiveOrganization()?->id)->toBe($zenith->id);
});

test('the first active organization is the active one whose name sorts first', function (): void {
    $zenith = Organization::factory()->create(['name' => 'Zenith']);
    $acme   = Organization::factory()->create(['name' => 'Acme']);

    $member = activeMemberOf($zenith);
    $acme->users()->attach($member, ['role_id' => $acme->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    expect($member->firstActiveOrganization()?->id)->toBe($acme->id);
});

test('any-ability checks accept permission enums, alone or in a list', function (): void {
    Permission::factory()->create(['name' => Can::AccessAdmin->value]);
    $admin  = User::factory()->create();
    $member = User::factory()->create();
    $admin->givePermissionTo([Can::AccessAdmin]);

    expect($admin->canAny(Can::AccessAdmin))->toBeTrue()
        ->and($admin->canAny([Can::ManageOrganizationCreation, Can::AccessAdmin]))->toBeTrue()
        ->and($admin->canAny([Can::ManageOrganizationCreation]))->toBeFalse()
        ->and($member->canAny([Can::ManageOrganizationCreation, Can::AccessAdmin]))->toBeFalse();
});

test('syncing permissions replaces the previous ones', function (): void {
    Permission::factory()->create(['name' => Can::AccessAdmin->value]);
    $creation = Permission::factory()->create(['name' => Can::ManageOrganizationCreation->value]);
    $user     = User::factory()->create();
    $user->givePermissionTo(Can::AccessAdmin);

    $user->syncPermissions([$creation->id]);

    expect($user->hasPermissionTo(Can::ManageOrganizationCreation))->toBeTrue()
        ->and($user->hasPermissionTo(Can::AccessAdmin))->toBeFalse();
});
