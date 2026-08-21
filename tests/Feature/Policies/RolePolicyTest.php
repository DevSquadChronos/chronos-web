<?php

declare(strict_types = 1);

use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

test('a user with ManageRoles can view and create roles', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    tenancy()->initialize($organization);

    expect($owner->can('viewAny', Role::class))->toBeTrue()
        ->and($owner->can('create', Role::class))->toBeTrue();

    tenancy()->end();
});

test('a user without ManageRoles cannot view or create roles', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role' => DefaultOrganizationRoles::MANAGER]);

    tenancy()->initialize($organization);

    expect($manager->can('viewAny', Role::class))->toBeFalse()
        ->and($manager->can('create', Role::class))->toBeFalse();

    tenancy()->end();
});

test('roles cannot be viewed or created outside a tenant context', function () {
    $owner = User::factory()->withOrganization()->create();

    expect(tenant())->toBeNull()
        ->and($owner->can('viewAny', Role::class))->toBeFalse()
        ->and($owner->can('create', Role::class))->toBeFalse();
});
