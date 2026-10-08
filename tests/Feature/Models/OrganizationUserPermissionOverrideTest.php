<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\OrganizationUserPermissionOverride;
use App\Models\User;
use OwenIt\Auditing\Models\Audit;

use function Pest\Laravel\actingAs;

test('a permission override belongs to an organization and a user', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $override = OrganizationUserPermissionOverride::forceCreate([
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

    OrganizationUserPermissionOverride::forceCreate([
        'organization_id' => $organization->id,
        'user_id'         => $owner->id,
        'permission'      => OrganizationPermission::ManageMembers,
        'granted'         => true,
    ]);

    expect(fn() => OrganizationUserPermissionOverride::forceCreate([
        'organization_id' => $organization->id,
        'user_id'         => $owner->id,
        'permission'      => OrganizationPermission::ManageMembers,
        'granted'         => false,
    ]))->toThrow(Illuminate\Database\QueryException::class);
});

test('granting a permission override writes an audit record', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner);

    $override = OrganizationUserPermissionOverride::forceCreate([
        'organization_id' => $organization->id,
        'user_id'         => $owner->id,
        'permission'      => OrganizationPermission::ManageMembers,
        'granted'         => true,
    ]);

    $audit = Audit::query()
        ->where('auditable_type', OrganizationUserPermissionOverride::class)
        ->where('auditable_id', $override->id)
        ->where('event', 'created')
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit->user_id)->toBe($owner->id);
});
