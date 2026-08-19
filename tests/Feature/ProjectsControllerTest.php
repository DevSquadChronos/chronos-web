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
                ->has('projects.data', 2)
                ->where('projects.data.0.name', 'Mobile App v2')
                ->where('projects.data.0.isArchived', false)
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
        ->assertSessionHasErrors(['name' => 'A project named "Website Redesign" already exists.']);

    expect($organization->run(fn() => Project::query()->count()))->toBe(1);
});

test('project name uniqueness ignores casing', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(fn() => Project::factory()->create(['name' => 'Website Redesign']));

    actingAs($owner)
        ->post(route('projects.store', ['organization' => $organization->slug]), ['name' => 'website redesign'])
        ->assertSessionHasErrors(['name' => 'A project named "Website Redesign" already exists.']);

    expect($organization->run(fn() => Project::query()->count()))->toBe(1);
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
        ->assertSessionHasErrors(['name' => 'A project named "Mobile App v2" already exists.']);

    expect($organization->run(fn() => Project::query()->findOrFail($project->id))->name)->toBe('Website Redesign');
});

test('an updated project name uniqueness ignores casing', function () {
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
        ->assertSessionHasErrors(['name' => 'A project named "Mobile App v2" already exists.']);

    expect($organization->run(fn() => Project::query()->findOrFail($project->id))->name)->toBe('Website Redesign');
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
                ->where('projects.data.0.name', 'Mobile App v2')
                ->where('projects.data.0.memberCount', 0)
                ->where('projects.data.1.name', 'Website Redesign')
                ->where('projects.data.1.memberCount', 2)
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
        ->get(route('projects.index', ['organization' => $organization->slug, 'search' => 'Mobile']))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->has('projects.data', 1)
                ->where('projects.data.0.name', 'Mobile App v2')
                ->where('filters.search', 'Mobile')
        );
});
