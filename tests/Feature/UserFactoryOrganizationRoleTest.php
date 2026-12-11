<?php

declare(strict_types = 1);

use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

test('withOrganization defaults to owner', function (): void {
    $user = User::factory()->withOrganization()->create();

    expect($user->isOwnerOf($user->currentOrganization))->toBeTrue();
});

test('withOrganization can assign a non-owner role', function (): void {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->create();

    $role = $user->organizationRole($user->currentOrganization);

    expect($role)->toBeInstanceOf(Role::class)
        ->and($role->label())->toBe('Product Manager')
        ->and($user->isOwnerOf($user->currentOrganization))->toBeFalse();
});
