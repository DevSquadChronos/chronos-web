<?php

declare(strict_types = 1);

use App\Models\User;
use App\Support\DefaultOrganizationRoles;

test('a member may edit their own entry', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    expect($member->can('update', $entry))->toBeTrue();
});

test('a member may not edit an entry belonging to another member', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $project      = editTimeProjectFor($organization, $owner);

    $entry = editTimeEntryFor($organization, $owner, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    $other = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($other, ['role' => DefaultOrganizationRoles::MEMBER]);

    expect($other->can('update', $entry))->toBeFalse();
});

test('a member may delete their own entry', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    expect($member->can('delete', $entry))->toBeTrue();
});

test('a member may not delete an entry belonging to another member', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $project      = editTimeProjectFor($organization, $owner);

    $entry = editTimeEntryFor($organization, $owner, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    $other = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($other, ['role' => DefaultOrganizationRoles::MEMBER]);

    expect($other->can('delete', $entry))->toBeFalse();
});
