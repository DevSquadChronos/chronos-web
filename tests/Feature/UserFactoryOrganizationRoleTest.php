<?php

declare(strict_types = 1);

use App\Enums\OrganizationRole;
use App\Models\User;

test('withOrganization defaults to owner', function () {
    $user = User::factory()->withOrganization()->create();

    expect($user->isOwnerOf($user->currentOrganization))->toBeTrue();
});

test('withOrganization can assign a non-owner role', function () {
    $user = User::factory()->withOrganization(role: OrganizationRole::Manager)->create();

    expect($user->organizationRole($user->currentOrganization))->toBe(OrganizationRole::Manager);
    expect($user->isOwnerOf($user->currentOrganization))->toBeFalse();
});
