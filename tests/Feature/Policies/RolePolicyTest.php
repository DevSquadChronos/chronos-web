<?php

declare(strict_types = 1);

use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

test('a user with ManageRoles can view and create roles', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    tenancy()->initialize($organization);

    expect($owner->can('viewAny', Role::class))->toBeTrue()
        ->and($owner->can('create', Role::class))->toBeTrue();

    tenancy()->end();
});

test('a user without ManageRoles cannot view or create roles', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    tenancy()->initialize($organization);

    expect($manager->can('viewAny', Role::class))->toBeFalse()
        ->and($manager->can('create', Role::class))->toBeFalse();

    tenancy()->end();
});

test('roles cannot be viewed or created outside a tenant context', function (): void {
    $owner = User::factory()->withOrganization()->create();

    expect(tenant())->toBeNull()
        ->and($owner->can('viewAny', Role::class))->toBeFalse()
        ->and($owner->can('create', Role::class))->toBeFalse();
});

test('a user with ManageRoles can delete a custom role but not a default role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    tenancy()->initialize($organization);

    $customRole = Role::create(['name' => 'Team Lead', 'slug' => Role::generateUniqueSlug('Team Lead')]);
    $memberRole = Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail();
    $ownerRole  = Role::query()->where('slug', DefaultOrganizationRoles::OWNER)->firstOrFail();

    expect($owner->can('delete', $customRole))->toBeTrue()
        ->and($owner->can('delete', $memberRole))->toBeFalse()
        ->and($owner->can('delete', $ownerRole))->toBeFalse();

    tenancy()->end();
});

test('none of the default roles can be deleted, even by an owner', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    tenancy()->initialize($organization);

    foreach (DefaultOrganizationRoles::builtIn() as $slug) {
        $role = Role::query()->where('slug', $slug)->firstOrFail();

        expect($owner->can('delete', $role))->toBeFalse();
    }

    tenancy()->end();
});

test('a user without ManageRoles cannot delete a custom role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    tenancy()->initialize($organization);

    $customRole = Role::create(['name' => 'Team Lead', 'slug' => Role::generateUniqueSlug('Team Lead')]);

    expect($manager->can('delete', $customRole))->toBeFalse();

    tenancy()->end();
});
