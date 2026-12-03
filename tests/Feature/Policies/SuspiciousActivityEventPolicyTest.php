<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Role;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

function securityPolicyUser(Organization $organization, int $roleId): User
{
    $user = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($user, ['role_id' => $roleId]);

    return $user;
}

test('a user with ViewSecurityEvents can list security events and change the status of other people\'s events', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin          = securityPolicyUser($organization, $organization->roleIdFor(DefaultOrganizationRoles::ADMIN));
    $customRole     = $organization->run(fn() => Role::factory()->withPermissions(OrganizationPermission::ViewSecurityEvents)->create());
    $securityKeeper = securityPolicyUser($organization, $customRole->id);
    $member         = securityPolicyUser($organization, $organization->roleIdFor(DefaultOrganizationRoles::MEMBER));

    tenancy()->initialize($organization);

    $event = SuspiciousActivityEvent::factory()->by($member)->create();

    foreach ([$owner, $admin, $securityKeeper] as $user) {
        expect($user->can('viewAny', SuspiciousActivityEvent::class))->toBeTrue()
            ->and($user->can('update', $event))->toBeTrue();
    }

    tenancy()->end();
});

test('nobody can change the status of an event about themselves', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = securityPolicyUser($organization, $organization->roleIdFor(DefaultOrganizationRoles::ADMIN));

    tenancy()->initialize($organization);

    foreach ([$owner, $admin] as $user) {
        $ownEvent = SuspiciousActivityEvent::factory()->by($user)->create();

        expect($user->can('viewAny', SuspiciousActivityEvent::class))->toBeTrue()
            ->and($user->can('update', $ownEvent))->toBeFalse();
    }

    tenancy()->end();
});

test('a user without ViewSecurityEvents cannot list or change security events', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = securityPolicyUser($organization, $organization->roleIdFor(DefaultOrganizationRoles::MANAGER));
    $member  = securityPolicyUser($organization, $organization->roleIdFor(DefaultOrganizationRoles::MEMBER));

    tenancy()->initialize($organization);

    $event = SuspiciousActivityEvent::factory()->by($owner)->create();

    foreach ([$manager, $member] as $user) {
        expect($user->can('viewAny', SuspiciousActivityEvent::class))->toBeFalse()
            ->and($user->can('update', $event))->toBeFalse();
    }

    tenancy()->end();
});
