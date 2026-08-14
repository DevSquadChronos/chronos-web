<?php

declare(strict_types = 1);

use App\Models\Role;
use App\Models\User;

test('withOrganization defaults to owner', function () {
    $user = User::factory()->withOrganization()->create();

    expect($user->isOwnerOf($user->currentOrganization))->toBeTrue();
});

test('withOrganization can assign a non-owner role', function () {
    $user = User::factory()->withOrganization(role: 'manager')->create();

    $role = $user->organizationRole($user->currentOrganization);

    expect($role)->toBeInstanceOf(Role::class);
    expect($role->label())->toBe('Manager');
    expect($user->isOwnerOf($user->currentOrganization))->toBeFalse();
});
