<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Alert;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

test('a user with ManageAlerts can view, create and update alerts', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    $alertKeeper = User::factory()->create(['current_organization_id' => $organization->id]);
    $customRole  = $organization->run(fn() => Role::factory()->withPermissions(OrganizationPermission::ManageAlerts)->create());
    $organization->users()->attach($alertKeeper, ['role_id' => $customRole->id]);

    tenancy()->initialize($organization);

    $alert = Alert::factory()->create();

    foreach ([$owner, $admin, $alertKeeper] as $user) {
        expect($user->can('viewAny', Alert::class))->toBeTrue()
            ->and($user->can('create', Alert::class))->toBeTrue()
            ->and($user->can('update', $alert))->toBeTrue();
    }

    tenancy()->end();
});

test('a user without ManageAlerts cannot view, create or update alerts', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    tenancy()->initialize($organization);

    $alert = Alert::factory()->create();

    foreach ([$manager, $member] as $user) {
        expect($user->can('viewAny', Alert::class))->toBeFalse()
            ->and($user->can('create', Alert::class))->toBeFalse()
            ->and($user->can('update', $alert))->toBeFalse();
    }

    tenancy()->end();
});
