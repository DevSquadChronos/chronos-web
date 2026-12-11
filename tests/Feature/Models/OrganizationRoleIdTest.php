<?php

declare(strict_types = 1);

use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Database\Eloquent\ModelNotFoundException;

test('roleIdFor returns the id of the organization role with that slug', function (): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;

    $memberRoleId = $organization->roles()->where('slug', DefaultOrganizationRoles::MEMBER)->value('id');

    expect($organization->roleIdFor(DefaultOrganizationRoles::MEMBER))->toBe($memberRoleId);
});

test('roleIdFor fails for a slug the organization does not have', function (): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;

    $organization->roleIdFor('deleted-role');
})->throws(ModelNotFoundException::class);
