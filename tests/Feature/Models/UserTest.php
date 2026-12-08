<?php

declare(strict_types = 1);

use App\Models\Organization;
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
