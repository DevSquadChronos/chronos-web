<?php

declare(strict_types = 1);

use App\Models\User;
use App\Support\DefaultOrganizationRoles;

test('a member may edit their own entry', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    expect($member->can('update', $entry))->toBeTrue();
});

test('a member may not edit an entry belonging to another member', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $project      = editTimeProjectFor($organization, $owner);

    $entry = editTimeEntryFor($organization, $owner, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    $other = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($other, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $organization->run(function () use ($other, $entry): void {
        expect($other->can('update', $entry))->toBeFalse();
    });
});

test('a member may delete their own entry', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    expect($member->can('delete', $entry))->toBeTrue();
});

test('a member may not delete an entry belonging to another member', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $project      = editTimeProjectFor($organization, $owner);

    $entry = editTimeEntryFor($organization, $owner, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    $other = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($other, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $organization->run(function () use ($other, $entry): void {
        expect($other->can('delete', $entry))->toBeFalse();
    });
});

test('an admin may edit and delete an active member entry', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin   = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member  = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);
    $project = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    $organization->run(function () use ($admin, $entry): void {
        expect($admin->can('update', $entry))->toBeTrue()
            ->and($admin->can('delete', $entry))->toBeTrue();
    });
});

test('an admin may not edit or delete a deactivated member entry', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin   = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member  = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);
    $project = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    $organization->run(function () use ($admin, $entry): void {
        expect($admin->can('update', $entry))->toBeFalse()
            ->and($admin->can('delete', $entry))->toBeFalse();
    });
});

test('a manager may not edit an entry logged outside the projects they share', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $member  = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $shared = editTimeProjectFor($organization, $manager, 'Shared Project');
    attachToProject($organization, $shared, $member);

    $private = editTimeProjectFor($organization, $member, 'Private Project');
    $entry   = editTimeEntryFor($organization, $member, $private, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    $organization->run(function () use ($manager, $entry): void {
        expect($manager->can('update', $entry))->toBeFalse()
            ->and($manager->can('delete', $entry))->toBeFalse();
    });
});

test('an admin may not edit or delete a member entry without a current organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin   = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member  = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);
    $project = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    expect($admin->can('update', $entry))->toBeFalse()
        ->and($admin->can('delete', $entry))->toBeFalse();
});
