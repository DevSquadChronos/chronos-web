<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

test('a user with ManageProjects can view and create projects', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    tenancy()->initialize($organization);

    $project = Project::factory()->create();

    expect($owner->can('viewAny', Project::class))->toBeTrue()
        ->and($owner->can('create', Project::class))->toBeTrue()
        ->and($owner->can('update', $project))->toBeTrue()
        ->and($owner->can('archive', $project))->toBeTrue()
        ->and($owner->can('restore', $project))->toBeTrue()
        ->and($admin->can('viewAny', Project::class))->toBeTrue()
        ->and($admin->can('create', Project::class))->toBeTrue()
        ->and($admin->can('update', $project))->toBeTrue()
        ->and($admin->can('archive', $project))->toBeTrue()
        ->and($admin->can('restore', $project))->toBeTrue();

    tenancy()->end();
});

test('a user without ManageProjects cannot view or create projects', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    tenancy()->initialize($organization);

    $project = Project::factory()->create();

    expect($manager->can('viewAny', Project::class))->toBeFalse()
        ->and($manager->can('create', Project::class))->toBeFalse()
        ->and($manager->can('update', $project))->toBeFalse()
        ->and($manager->can('archive', $project))->toBeFalse()
        ->and($manager->can('restore', $project))->toBeFalse()
        ->and($member->can('viewAny', Project::class))->toBeFalse()
        ->and($member->can('create', Project::class))->toBeFalse()
        ->and($member->can('update', $project))->toBeFalse()
        ->and($member->can('archive', $project))->toBeFalse()
        ->and($member->can('restore', $project))->toBeFalse();

    tenancy()->end();
});

test('an archived project cannot be updated even with ManageProjects', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    tenancy()->initialize($organization);

    $project = Project::factory()->archived()->create();

    expect($owner->can('update', $project))->toBeFalse()
        ->and($owner->can('restore', $project))->toBeTrue();

    tenancy()->end();
});

test('projects cannot be viewed or created outside a tenant context', function () {
    $owner = User::factory()->withOrganization()->create();

    expect(tenant())->toBeNull()
        ->and($owner->can('viewAny', Project::class))->toBeFalse()
        ->and($owner->can('create', Project::class))->toBeFalse();
});

test('managing integrations follows ManageProjects and stops on archived projects', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    tenancy()->initialize($organization);

    $project  = Project::factory()->create();
    $archived = Project::factory()->archived()->create();

    expect($owner->can('manageIntegrations', $project))->toBeTrue()
        ->and($admin->can('manageIntegrations', $project))->toBeTrue()
        ->and($manager->can('manageIntegrations', $project))->toBeFalse()
        ->and($member->can('manageIntegrations', $project))->toBeFalse()
        ->and($owner->can('manageIntegrations', $archived))->toBeFalse();

    tenancy()->end();
});
