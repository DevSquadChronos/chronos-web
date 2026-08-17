<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\OrganizationUserPermissionOverride;
use App\Models\User;

test('a permission override belongs to an organization and a user', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $override = OrganizationUserPermissionOverride::create([
        'organization_id' => $organization->id,
        'user_id'         => $owner->id,
        'permission'      => OrganizationPermission::ManageMembers,
        'granted'         => true,
    ]);

    expect($override->organization->id)->toBe($organization->id)
        ->and($override->user->id)->toBe($owner->id)
        ->and($override->permission)->toBe(OrganizationPermission::ManageMembers)
        ->and($override->granted)->toBeTrue();
});

test('organization_id, user_id, and permission are unique together', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    OrganizationUserPermissionOverride::create([
        'organization_id' => $organization->id,
        'user_id'         => $owner->id,
        'permission'      => OrganizationPermission::ManageMembers,
        'granted'         => true,
    ]);

    expect(fn() => OrganizationUserPermissionOverride::create([
        'organization_id' => $organization->id,
        'user_id'         => $owner->id,
        'permission'      => OrganizationPermission::ManageMembers,
        'granted'         => false,
    ]))->toThrow(Illuminate\Database\QueryException::class);
});
