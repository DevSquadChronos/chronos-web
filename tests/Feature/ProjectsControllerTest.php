<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

test('a user with ManageProjects sees the projects page', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () {
        Project::factory()->create(['name' => 'Website Redesign']);
        Project::factory()->create(['name' => 'Mobile App v2']);
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->component('projects')
                ->has('activeProjects.data', 2)
                ->where('activeProjects.data.0.name', 'Mobile App v2')
                ->where('activeProjects.data.0.isArchived', false)
        );
});

test('a workspace admin can view and create projects', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role' => DefaultOrganizationRoles::ADMIN]);

    actingAs($admin)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertOk();

    actingAs($admin)
        ->post(route('projects.store', ['organization' => $organization->slug]), ['name' => 'Client Onboarding'])
        ->assertRedirect();

    expect($organization->run(fn() => Project::query()->where('name', 'Client Onboarding')->exists()))->toBeTrue();
});

test('a user without ManageProjects cannot view the projects page', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($member)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertForbidden();
});

test('a user without ManageProjects cannot create a project', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role' => DefaultOrganizationRoles::MANAGER]);

    actingAs($manager)
        ->post(route('projects.store', ['organization' => $organization->slug]), ['name' => 'Sneaky Project'])
        ->assertForbidden();

    expect($organization->run(fn() => Project::query()->count()))->toBe(0);
});

test('a project can be created with a name and a description', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('projects.store', ['organization' => $organization->slug]), [
            'name'        => 'Website Redesign',
            'description' => 'Marketing site refresh ahead of the Q4 launch',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $project = $organization->run(fn() => Project::query()->firstOrFail());

    expect($project->name)->toBe('Website Redesign')
        ->and($project->description)->toBe('Marketing site refresh ahead of the Q4 launch');
});

test('a project can be created without a description', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('projects.store', ['organization' => $organization->slug]), ['name' => 'Internal Tools'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($organization->run(fn() => Project::query()->firstOrFail())->description)->toBeNull();
});

test('a new project is active by default', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('projects.store', ['organization' => $organization->slug]), ['name' => 'Mobile App v2'])
        ->assertRedirect();

    $project = $organization->run(fn() => Project::query()->firstOrFail());

    expect($project->archived_at)->toBeNull()
        ->and($project->isArchived())->toBeFalse();
});

test('a project requires a name', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('projects.store', ['organization' => $organization->slug]), ['name' => ''])
        ->assertSessionHasErrors('name');

    expect($organization->run(fn() => Project::query()->count()))->toBe(0);
});

test('a project name must be unique within the organization', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(fn() => Project::factory()->create(['name' => 'Website Redesign']));

    actingAs($owner)
        ->post(route('projects.store', ['organization' => $organization->slug]), ['name' => 'Website Redesign'])
        ->assertSessionHasErrors(['name' => 'The name has already been taken.']);

    expect($organization->run(fn() => Project::query()->count()))->toBe(1);
});

/**
 * Uniqueness is delegated to the database, so casing follows the tenant
 * connection's collation. Tenants run on SQLite under test, where string
 * comparison is case-sensitive.
 */
test('project name uniqueness follows the database collation', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(fn() => Project::factory()->create(['name' => 'Website Redesign']));

    actingAs($owner)
        ->post(route('projects.store', ['organization' => $organization->slug]), ['name' => 'website redesign'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($organization->run(fn() => Project::query()->count()))->toBe(2);
});

test('the same project name can exist in a different organization', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(fn() => Project::factory()->create(['name' => 'Website Redesign']));

    $otherOwner        = User::factory()->withOrganization()->create();
    $otherOrganization = $otherOwner->currentOrganization;

    actingAs($otherOwner)
        ->post(route('projects.store', ['organization' => $otherOrganization->slug]), ['name' => 'Website Redesign'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($otherOrganization->run(fn() => Project::query()->where('name', 'Website Redesign')->exists()))->toBeTrue();
});

test('a project name and description can be updated', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create([
        'name'        => 'Website Redesign',
        'description' => 'Old description',
    ]));

    actingAs($owner)
        ->put(route('projects.update', ['organization' => $organization->slug, 'project' => $project->id]), [
            'name'        => 'Marketing Site Refresh',
            'description' => 'Marketing site refresh ahead of the Q4 launch',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $project = $organization->run(fn() => Project::query()->findOrFail($project->id));

    expect($project->name)->toBe('Marketing Site Refresh')
        ->and($project->description)->toBe('Marketing site refresh ahead of the Q4 launch');
});

test('a project description can be cleared', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create([
        'name'        => 'Website Redesign',
        'description' => 'Marketing site refresh ahead of the Q4 launch',
    ]));

    actingAs($owner)
        ->put(route('projects.update', ['organization' => $organization->slug, 'project' => $project->id]), [
            'name'        => 'Website Redesign',
            'description' => '',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($organization->run(fn() => Project::query()->findOrFail($project->id))->description)->toBeNull();
});

test('a project can be saved without changing its name', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create([
        'name'        => 'Website Redesign',
        'description' => 'Old description',
    ]));

    actingAs($owner)
        ->put(route('projects.update', ['organization' => $organization->slug, 'project' => $project->id]), [
            'name'        => 'Website Redesign',
            'description' => 'A fresher description',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($organization->run(fn() => Project::query()->findOrFail($project->id))->description)->toBe('A fresher description');
});

test('a user without ManageProjects cannot update a project', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create(['name' => 'Website Redesign']));

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role' => DefaultOrganizationRoles::MANAGER]);

    actingAs($manager)
        ->put(route('projects.update', ['organization' => $organization->slug, 'project' => $project->id]), [
            'name' => 'Sneaky Rename',
        ])
        ->assertForbidden();

    expect($organization->run(fn() => Project::query()->findOrFail($project->id))->name)->toBe('Website Redesign');
});

test('an archived project cannot be updated', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->archived()->create(['name' => 'Website Redesign']));

    actingAs($owner)
        ->put(route('projects.update', ['organization' => $organization->slug, 'project' => $project->id]), [
            'name' => 'Sneaky Rename',
        ])
        ->assertForbidden();

    expect($organization->run(fn() => Project::query()->findOrFail($project->id))->name)->toBe('Website Redesign');
});

test('an updated project requires a name', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create(['name' => 'Website Redesign']));

    actingAs($owner)
        ->put(route('projects.update', ['organization' => $organization->slug, 'project' => $project->id]), ['name' => ''])
        ->assertSessionHasErrors('name');

    expect($organization->run(fn() => Project::query()->findOrFail($project->id))->name)->toBe('Website Redesign');
});

test('an updated project name must be unique within the organization', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () {
        Project::factory()->create(['name' => 'Mobile App v2']);

        return Project::factory()->create(['name' => 'Website Redesign']);
    });

    actingAs($owner)
        ->put(route('projects.update', ['organization' => $organization->slug, 'project' => $project->id]), [
            'name' => 'Mobile App v2',
        ])
        ->assertSessionHasErrors('name');

    expect($organization->run(fn() => Project::query()->findOrFail($project->id))->name)->toBe('Website Redesign');
});

test('an updated project name uniqueness follows the database collation', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () {
        Project::factory()->create(['name' => 'Mobile App v2']);

        return Project::factory()->create(['name' => 'Website Redesign']);
    });

    actingAs($owner)
        ->put(route('projects.update', ['organization' => $organization->slug, 'project' => $project->id]), [
            'name' => 'mobile app v2',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($organization->run(fn() => Project::query()->findOrFail($project->id))->name)->toBe('mobile app v2');
});

test('the projects list shows how many members each project has', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $memberA = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($memberA, ['role' => DefaultOrganizationRoles::MEMBER]);

    $memberB = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($memberB, ['role' => DefaultOrganizationRoles::MEMBER]);

    $organization->run(function () use ($memberA, $memberB) {
        $project = Project::factory()->create(['name' => 'Website Redesign']);

        DB::table('project_user')->insert([
            ['project_id' => $project->id, 'user_id' => $memberA->id, 'created_at' => now(), 'updated_at' => now()],
            ['project_id' => $project->id, 'user_id' => $memberB->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        Project::factory()->create(['name' => 'Mobile App v2']);
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->where('activeProjects.data.0.name', 'Mobile App v2')
                ->where('activeProjects.data.0.memberCount', 0)
                ->where('activeProjects.data.1.name', 'Website Redesign')
                ->where('activeProjects.data.1.memberCount', 2)
        );
});

test('the projects list can be searched', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () {
        Project::factory()->create(['name' => 'Website Redesign']);
        Project::factory()->create(['name' => 'Mobile App v2']);
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug, 'activeSearch' => 'Mobile']))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->has('activeProjects.data', 1)
                ->where('activeProjects.data.0.name', 'Mobile App v2')
                ->where('activeFilters.search', 'Mobile')
        );
});

test('a project can be archived', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create(['name' => 'Website Redesign']));

    actingAs($owner)
        ->post(route('projects.archive', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $project = $organization->run(fn() => Project::query()->findOrFail($project->id));

    expect($project->archived_at)->not->toBeNull()
        ->and($project->isArchived())->toBeTrue();
});

test('archiving a project keeps its data', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create([
        'name'        => 'Website Redesign',
        'description' => 'Marketing site refresh ahead of the Q4 launch',
    ]));

    actingAs($owner)
        ->post(route('projects.archive', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertRedirect();

    $project = $organization->run(fn() => Project::query()->findOrFail($project->id));

    expect($project->name)->toBe('Website Redesign')
        ->and($project->description)->toBe('Marketing site refresh ahead of the Q4 launch')
        ->and($organization->run(fn() => Project::query()->count()))->toBe(1);
});

test('archiving an already archived project keeps the original timestamp', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $archivedAt = now()->subWeek()->startOfSecond();

    $project = $organization->run(fn() => Project::factory()->create([
        'name'        => 'Website Redesign',
        'archived_at' => $archivedAt,
    ]));

    actingAs($owner)
        ->post(route('projects.archive', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertRedirect();

    $project = $organization->run(fn() => Project::query()->findOrFail($project->id));

    expect($project->archived_at->equalTo($archivedAt))->toBeTrue();
});

test('a user without ManageProjects cannot archive a project', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create(['name' => 'Website Redesign']));

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role' => DefaultOrganizationRoles::MANAGER]);

    actingAs($manager)
        ->post(route('projects.archive', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertForbidden();

    expect($organization->run(fn() => Project::query()->findOrFail($project->id))->archived_at)->toBeNull();
});

test('an archived project can be restored', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->archived()->create(['name' => 'Website Redesign']));

    actingAs($owner)
        ->post(route('projects.restore', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $project = $organization->run(fn() => Project::query()->findOrFail($project->id));

    expect($project->archived_at)->toBeNull()
        ->and($project->isArchived())->toBeFalse();
});

test('restoring a project keeps its data', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->archived()->create([
        'name'        => 'Website Redesign',
        'description' => 'Marketing site refresh ahead of the Q4 launch',
    ]));

    actingAs($owner)
        ->post(route('projects.restore', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertRedirect();

    $project = $organization->run(fn() => Project::query()->findOrFail($project->id));

    expect($project->name)->toBe('Website Redesign')
        ->and($project->description)->toBe('Marketing site refresh ahead of the Q4 launch')
        ->and($organization->run(fn() => Project::query()->count()))->toBe(1);
});

test('a restored project moves back to the active listing', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->archived()->create(['name' => 'Legacy Portal']));

    actingAs($owner)
        ->post(route('projects.restore', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertRedirect();

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertInertia(
            fn($page) => $page
                ->has('activeProjects.data', 1)
                ->where('activeProjects.data.0.name', 'Legacy Portal')
                ->where('activeProjects.data.0.isArchived', false)
                ->where('activeProjects.total', 1)
                ->has('archivedProjects.data', 0)
                ->where('archivedProjects.total', 0)
        );
});

test('restoring an active project leaves it active', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create(['name' => 'Website Redesign']));

    actingAs($owner)
        ->post(route('projects.restore', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($organization->run(fn() => Project::query()->findOrFail($project->id))->archived_at)->toBeNull();
});

test('a user without ManageProjects cannot restore a project', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->archived()->create(['name' => 'Website Redesign']));

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role' => DefaultOrganizationRoles::MANAGER]);

    actingAs($manager)
        ->post(route('projects.restore', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertForbidden();

    expect($organization->run(fn() => Project::query()->findOrFail($project->id))->archived_at)->not->toBeNull();
});

test('the active listing excludes archived projects', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () {
        Project::factory()->create(['name' => 'Website Redesign']);
        Project::factory()->archived()->create(['name' => 'Legacy Portal']);
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->has('activeProjects.data', 1)
                ->where('activeProjects.data.0.name', 'Website Redesign')
                ->where('activeProjects.data.0.isArchived', false)
        );
});

test('the archived listing only holds archived projects', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () {
        Project::factory()->create(['name' => 'Website Redesign']);
        Project::factory()->archived()->create(['name' => 'Legacy Portal']);
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->has('archivedProjects.data', 1)
                ->where('archivedProjects.data.0.name', 'Legacy Portal')
                ->where('archivedProjects.data.0.isArchived', true)
        );
});

test('both listings are returned in a single response so the tabs need no request', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () {
        Project::factory()->create(['name' => 'Website Redesign']);
        Project::factory()->archived()->create(['name' => 'Legacy Portal']);
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->has('activeProjects.data', 1)
                ->has('archivedProjects.data', 1)
                ->has('activeFilters')
                ->has('archivedFilters')
        );
});

test('archived projects are excluded from the active listing total', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () {
        Project::factory()->create(['name' => 'Website Redesign']);
        Project::factory()->create(['name' => 'Mobile App v2']);
        Project::factory()->archived()->create(['name' => 'Legacy Portal']);
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->where('activeProjects.total', 2)
                ->where('archivedProjects.total', 1)
        );
});

test('each listing keeps its own search', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () {
        Project::factory()->create(['name' => 'Website Redesign']);
        Project::factory()->create(['name' => 'Mobile App v2']);
        Project::factory()->archived()->create(['name' => 'Website Archive']);
        Project::factory()->archived()->create(['name' => 'Legacy Portal']);
    });

    actingAs($owner)
        ->get(route('projects.index', [
            'organization'   => $organization->slug,
            'activeSearch'   => 'Website',
            'archivedSearch' => 'Legacy',
        ]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->has('activeProjects.data', 1)
                ->where('activeProjects.data.0.name', 'Website Redesign')
                ->has('archivedProjects.data', 1)
                ->where('archivedProjects.data.0.name', 'Legacy Portal')
        );
});

test('the projects list rejects an unknown sort direction', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug, 'activeSort' => 'sideways']))
        ->assertSessionHasErrors('activeSort');

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug, 'archivedSort' => 'sideways']))
        ->assertSessionHasErrors('archivedSort');
});
