<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

test('a user with ManageProjects sees the projects page', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function (): void {
        Project::factory()->create(['name' => 'Website Redesign']);
        Project::factory()->create(['name' => 'Mobile App v2']);
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->component('projects')
                ->where('filters.tab', 'all')
                ->has('projects.data', 2)
                ->where('projects.data.0.name', 'Mobile App v2')
                ->where('projects.data.0.isArchived', false)
        );
});

test('the google calendar system project is not listed nor counted on the projects page', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function (): void {
        Project::factory()->create(['name' => 'Website Redesign']);
        Project::factory()->create(['name' => Project::CALENDAR_NAME, 'is_calendar' => true]);
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->has('projects.data', 1)
                ->where('projects.data.0.name', 'Website Redesign')
                ->where('counts', ['all' => 1, 'active' => 1, 'archived' => 0])
        );
});

test('the google calendar system project cannot be opened or managed', function (string $method, string $routeName): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $project      = $organization->run(fn() => Project::factory()->create(['name' => Project::CALENDAR_NAME, 'is_calendar' => true]));

    actingAs($owner)
        ->{$method}(route($routeName, ['organization' => $organization->slug, 'project' => $project->id]), ['name' => 'Meetings'])
        ->assertNotFound();

    expect($organization->run(fn() => $project->fresh()))
        ->name->toBe(Project::CALENDAR_NAME)
        ->archived_at->toBeNull();
})->with([
    'show'    => ['get', 'projects.show'],
    'update'  => ['put', 'projects.update'],
    'archive' => ['post', 'projects.archive'],
    'members' => ['post', 'projects.members.store'],
    'tasks'   => ['post', 'projects.tasks.store'],
]);

test('a workspace admin can view and create projects', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    actingAs($admin)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertOk();

    actingAs($admin)
        ->post(route('projects.store', ['organization' => $organization->slug]), ['name' => 'Client Onboarding'])
        ->assertRedirect();

    expect($organization->run(fn() => Project::query()->where('name', 'Client Onboarding')->exists()))->toBeTrue();
});

test('a user without ManageProjects cannot view the projects page', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($member)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertForbidden();
});

test('a user without ManageProjects cannot create a project', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    actingAs($manager)
        ->post(route('projects.store', ['organization' => $organization->slug]), ['name' => 'Sneaky Project'])
        ->assertForbidden();

    expect($organization->run(fn() => Project::query()->count()))->toBe(0);
});

test('a project can be created with a name and a description', function (): void {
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

test('a project can be created without a description', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('projects.store', ['organization' => $organization->slug]), ['name' => 'Internal Tools'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($organization->run(fn() => Project::query()->firstOrFail())->description)->toBeNull();
});

test('a new project is active by default', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('projects.store', ['organization' => $organization->slug]), ['name' => 'Mobile App v2'])
        ->assertRedirect();

    $project = $organization->run(fn() => Project::query()->firstOrFail());

    expect($project->archived_at)->toBeNull()
        ->and($project->isArchived())->toBeFalse();
});

test('a project requires a name', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('projects.store', ['organization' => $organization->slug]), ['name' => ''])
        ->assertSessionHasErrors('name');

    expect($organization->run(fn() => Project::query()->count()))->toBe(0);
});

test('a project name longer than 50 characters is rejected', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('projects.store', ['organization' => $organization->slug]), ['name' => str_repeat('a', 51)])
        ->assertSessionHasErrors('name');

    expect($organization->run(fn() => Project::query()->count()))->toBe(0);
});

test('a project name must be unique within the organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(fn() => Project::factory()->create(['name' => 'Website Redesign']));

    actingAs($owner)
        ->post(route('projects.store', ['organization' => $organization->slug]), ['name' => 'Website Redesign'])
        ->assertSessionHasErrors(['name' => 'The name has already been taken.']);

    expect($organization->run(fn() => Project::query()->count()))->toBe(1);
});

test('a project can take the name of the google calendar system project', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(fn() => Project::factory()->create(['name' => Project::CALENDAR_NAME, 'is_calendar' => true]));

    actingAs($owner)
        ->post(route('projects.store', ['organization' => $organization->slug]), ['name' => Project::CALENDAR_NAME])
        ->assertSessionHasNoErrors();

    expect($organization->run(fn() => Project::query()->where('name', Project::CALENDAR_NAME)->orderBy('id')->pluck('is_calendar')->all()))->toBe([true, false]);
});

test('project name uniqueness ignores letter case within an organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(fn() => Project::factory()->create(['name' => 'Website Redesign']));

    actingAs($owner)
        ->post(route('projects.store', ['organization' => $organization->slug]), ['name' => 'website redesign'])
        ->assertSessionHasErrors('name');

    expect($organization->run(fn() => Project::query()->count()))->toBe(1);
});

test('the same project name can exist in a different organization', function (): void {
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

test('a project name and description can be updated', function (): void {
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

test('a project description can be cleared', function (): void {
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

test('a project can be saved without changing its name', function (): void {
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

test('a user without ManageProjects cannot update a project', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create(['name' => 'Website Redesign']));

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    actingAs($manager)
        ->put(route('projects.update', ['organization' => $organization->slug, 'project' => $project->id]), [
            'name' => 'Sneaky Rename',
        ])
        ->assertForbidden();

    expect($organization->run(fn() => Project::query()->findOrFail($project->id))->name)->toBe('Website Redesign');
});

test('an archived project cannot be updated', function (): void {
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

test('an updated project requires a name', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create(['name' => 'Website Redesign']));

    actingAs($owner)
        ->put(route('projects.update', ['organization' => $organization->slug, 'project' => $project->id]), ['name' => ''])
        ->assertSessionHasErrors('name');

    expect($organization->run(fn() => Project::query()->findOrFail($project->id))->name)->toBe('Website Redesign');
});

test('an updated project name longer than 50 characters is rejected', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create(['name' => 'Website Redesign']));

    actingAs($owner)
        ->put(route('projects.update', ['organization' => $organization->slug, 'project' => $project->id]), ['name' => str_repeat('a', 51)])
        ->assertSessionHasErrors('name');

    expect($organization->run(fn() => Project::query()->findOrFail($project->id))->name)->toBe('Website Redesign');
});

test('a project that already has a name longer than 50 characters can be saved without renaming it', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $longName     = str_repeat('a', 80);

    $project = $organization->run(fn() => Project::factory()->create(['name' => $longName]));

    actingAs($owner)
        ->put(route('projects.update', ['organization' => $organization->slug, 'project' => $project->id]), [
            'name'        => $longName,
            'description' => 'Updated description',
        ])
        ->assertSessionHasNoErrors();

    expect($organization->run(fn() => Project::query()->findOrFail($project->id))->description)->toBe('Updated description');
});

test('an updated project name must be unique within the organization', function (): void {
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

test('a project can be renamed to the name of the google calendar system project', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () {
        Project::factory()->create(['name' => Project::CALENDAR_NAME, 'is_calendar' => true]);

        return Project::factory()->create(['name' => 'Website Redesign']);
    });

    actingAs($owner)
        ->put(route('projects.update', ['organization' => $organization->slug, 'project' => $project->id]), ['name' => Project::CALENDAR_NAME])
        ->assertSessionHasNoErrors();

    expect($organization->run(fn() => Project::query()->findOrFail($project->id))->name)->toBe(Project::CALENDAR_NAME);
});

test('an updated project name uniqueness ignores letter case within an organization', function (): void {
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
        ->assertSessionHasErrors('name');

    expect($organization->run(fn() => Project::query()->findOrFail($project->id))->name)->toBe('Website Redesign');
});

test('the projects list shows how many members each project has', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $memberA = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($memberA, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $memberB = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($memberB, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $organization->run(function () use ($memberA, $memberB): void {
        $project = Project::factory()->create(['name' => 'Website Redesign']);

        DB::table('project_user')->insert([
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $memberA->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $memberB->id, 'created_at' => now(), 'updated_at' => now()],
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

test('the projects list can be searched', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function (): void {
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

test('a project can be archived', function (): void {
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

test('archiving a project keeps its data', function (): void {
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

test('archiving an already archived project keeps the original timestamp', function (): void {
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

test('a user without ManageProjects cannot archive a project', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create(['name' => 'Website Redesign']));

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    actingAs($manager)
        ->post(route('projects.archive', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertForbidden();

    expect($organization->run(fn() => Project::query()->findOrFail($project->id))->archived_at)->toBeNull();
});

test('an archived project can be restored', function (): void {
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

test('restoring a project keeps its data', function (): void {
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

test('a restored project moves back to the active listing', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->archived()->create(['name' => 'Legacy Portal']));

    actingAs($owner)
        ->post(route('projects.restore', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertRedirect();

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug, 'tab' => 'active']))
        ->assertInertia(
            fn($page) => $page
                ->has('projects.data', 1)
                ->where('projects.data.0.name', 'Legacy Portal')
                ->where('projects.data.0.isArchived', false)
                ->where('projects.total', 1)
        );

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug, 'tab' => 'archived']))
        ->assertInertia(
            fn($page) => $page
                ->has('projects.data', 0)
                ->where('projects.total', 0)
        );
});

test('restoring an active project leaves it active', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create(['name' => 'Website Redesign']));

    actingAs($owner)
        ->post(route('projects.restore', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($organization->run(fn() => Project::query()->findOrFail($project->id))->archived_at)->toBeNull();
});

test('a user without ManageProjects cannot restore a project', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->archived()->create(['name' => 'Website Redesign']));

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    actingAs($manager)
        ->post(route('projects.restore', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertForbidden();

    expect($organization->run(fn() => Project::query()->findOrFail($project->id))->archived_at)->not->toBeNull();
});

test('the active listing excludes archived projects', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function (): void {
        Project::factory()->create(['name' => 'Website Redesign']);
        Project::factory()->archived()->create(['name' => 'Legacy Portal']);
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug, 'tab' => 'active']))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->has('projects.data', 1)
                ->where('projects.data.0.name', 'Website Redesign')
                ->where('projects.data.0.isArchived', false)
        );
});

test('the archived listing only holds archived projects', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function (): void {
        Project::factory()->create(['name' => 'Website Redesign']);
        Project::factory()->archived()->create(['name' => 'Legacy Portal']);
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug, 'tab' => 'archived']))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->has('projects.data', 1)
                ->where('projects.data.0.name', 'Legacy Portal')
                ->where('projects.data.0.isArchived', true)
        );
});

test('the response includes unfiltered tab counts so the tab switcher needs no separate request for badges', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function (): void {
        Project::factory()->create(['name' => 'Website Redesign']);
        Project::factory()->archived()->create(['name' => 'Legacy Portal']);
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->where('counts.all', 2)
                ->where('counts.active', 1)
                ->where('counts.archived', 1)
        );
});

test('tab counts stay unfiltered regardless of which tab is selected', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function (): void {
        Project::factory()->create(['name' => 'Website Redesign']);
        Project::factory()->create(['name' => 'Mobile App v2']);
        Project::factory()->archived()->create(['name' => 'Legacy Portal']);
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug, 'tab' => 'archived']))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->where('counts.all', 3)
                ->where('counts.active', 2)
                ->where('counts.archived', 1)
                ->has('projects.data', 1)
        );
});

test('search stays scoped to the currently selected tab', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function (): void {
        Project::factory()->create(['name' => 'Website Redesign']);
        Project::factory()->create(['name' => 'Mobile App v2']);
        Project::factory()->archived()->create(['name' => 'Website Archive']);
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug, 'tab' => 'active', 'search' => 'Website']))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->has('projects.data', 1)
                ->where('projects.data.0.name', 'Website Redesign')
        );

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug, 'tab' => 'archived', 'search' => 'Website']))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->has('projects.data', 1)
                ->where('projects.data.0.name', 'Website Archive')
        );
});

test('a member id from a different organization is silently ignored', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $otherOwner = User::factory()->withOrganization()->create();

    $organization->run(fn() => Project::factory()->create(['name' => 'Website Redesign']));

    actingAs($owner)
        ->get(route('projects.index', [
            'organization' => $organization->slug,
            'members'      => [$otherOwner->id],
        ]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->where('filters.members', [])
                ->has('projects.data', 1)
        );
});

test('the members filter matches a project if it includes any of the selected people', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $alice = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($alice, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $bob = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($bob, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $carol = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($carol, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $organization->run(function () use ($alice, $bob, $carol): void {
        $withAlice = Project::factory()->create(['name' => 'With Alice']);
        $withBob   = Project::factory()->create(['name' => 'With Bob']);
        $withCarol = Project::factory()->create(['name' => 'With Carol']);

        DB::table('project_user')->insert([
            ['organization_id' => $withAlice->organization_id, 'project_id' => $withAlice->id, 'user_id' => $alice->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $withBob->organization_id, 'project_id' => $withBob->id, 'user_id' => $bob->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $withCarol->organization_id, 'project_id' => $withCarol->id, 'user_id' => $carol->id, 'created_at' => now(), 'updated_at' => now()],
        ]);
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug, 'members' => [$alice->id, $bob->id]]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->has('projects.data', 2)
                ->where('projects.data.0.name', 'With Alice')
                ->where('projects.data.1.name', 'With Bob')
        );
});

test('the status counts reflect the members filter', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $alice = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($alice, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $bob = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($bob, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $organization->run(function () use ($alice, $bob): void {
        $aliceActive   = Project::factory()->create(['name' => 'Alice Active']);
        $aliceArchived = Project::factory()->archived()->create(['name' => 'Alice Archived']);
        $bobActive     = Project::factory()->create(['name' => 'Bob Active']);

        DB::table('project_user')->insert([
            ['organization_id' => $aliceActive->organization_id, 'project_id' => $aliceActive->id, 'user_id' => $alice->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $aliceArchived->organization_id, 'project_id' => $aliceArchived->id, 'user_id' => $alice->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $bobActive->organization_id, 'project_id' => $bobActive->id, 'user_id' => $bob->id, 'created_at' => now(), 'updated_at' => now()],
        ]);
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug, 'members' => [$alice->id]]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->where('counts.all', 2)
                ->where('counts.active', 1)
                ->where('counts.archived', 1)
        );
});

test('members and search filters combine', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $alice = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($alice, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $organization->run(function () use ($alice): void {
        $match = Project::factory()->create(['name' => 'Website Redesign']);
        DB::table('project_user')->insert([
            ['organization_id' => $match->organization_id, 'project_id' => $match->id, 'user_id' => $alice->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $sameMemberDifferentName = Project::factory()->create(['name' => 'Mobile App v2']);
        DB::table('project_user')->insert([
            ['organization_id' => $sameMemberDifferentName->organization_id, 'project_id' => $sameMemberDifferentName->id, 'user_id' => $alice->id, 'created_at' => now(), 'updated_at' => now()],
        ]);
    });

    actingAs($owner)
        ->get(route('projects.index', [
            'organization' => $organization->slug,
            'members'      => [$alice->id],
            'search'       => 'Website',
        ]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->has('projects.data', 1)
                ->where('projects.data.0.name', 'Website Redesign')
        );
});

test('the members list carries every project member so the stack can name the overflow', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $members = User::factory()->count(7)->create(['current_organization_id' => $organization->id]);
    $members->each(fn(User $member) => $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]));

    $organization->run(function () use ($members): void {
        $project = Project::factory()->create(['name' => 'Website Redesign']);

        DB::table('project_user')->insert(
            $members->map(fn(User $member) => [
                'organization_id' => $project->organization_id,
                'project_id'      => $project->id,
                'user_id'         => $member->id,
                'created_at'      => now(),
                'updated_at'      => now(),
            ])->all()
        );
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->where('projects.data.0.memberCount', 7)
                ->has('projects.data.0.members', 7)
        );
});

test('an archived project reports status archived', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(fn() => Project::factory()->archived()->create(['name' => 'Legacy Portal']));

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(fn($page) => $page->where('projects.data.0.status', 'archived'));
});

test('the members filter combines with the active tab', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $alice = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($alice, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $organization->run(function () use ($alice): void {
        $activeWithAlice = Project::factory()->create(['name' => 'Active With Alice']);
        DB::table('project_user')->insert([
            ['organization_id' => $activeWithAlice->organization_id, 'project_id' => $activeWithAlice->id, 'user_id' => $alice->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $archivedWithAlice = Project::factory()->archived()->create(['name' => 'Archived With Alice']);
        DB::table('project_user')->insert([
            ['organization_id' => $archivedWithAlice->organization_id, 'project_id' => $archivedWithAlice->id, 'user_id' => $alice->id, 'created_at' => now(), 'updated_at' => now()],
        ]);
    });

    actingAs($owner)
        ->get(route('projects.index', [
            'organization' => $organization->slug,
            'members'      => [$alice->id],
            'tab'          => 'active',
        ]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->has('projects.data', 1)
                ->where('projects.data.0.name', 'Active With Alice')
        );
});

test('the members filter combines with the archived tab', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $alice = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($alice, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $organization->run(function () use ($alice): void {
        $activeWithAlice = Project::factory()->create(['name' => 'Active With Alice']);
        DB::table('project_user')->insert([
            ['organization_id' => $activeWithAlice->organization_id, 'project_id' => $activeWithAlice->id, 'user_id' => $alice->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $archivedWithAlice = Project::factory()->archived()->create(['name' => 'Archived With Alice']);
        DB::table('project_user')->insert([
            ['organization_id' => $archivedWithAlice->organization_id, 'project_id' => $archivedWithAlice->id, 'user_id' => $alice->id, 'created_at' => now(), 'updated_at' => now()],
        ]);
    });

    actingAs($owner)
        ->get(route('projects.index', [
            'organization' => $organization->slug,
            'members'      => [$alice->id],
            'tab'          => 'archived',
        ]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->has('projects.data', 1)
                ->where('projects.data.0.name', 'Archived With Alice')
        );
});

test('members, tab, and search filters all combine together', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $alice = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($alice, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $organization->run(function () use ($alice): void {
        $match = Project::factory()->create(['name' => 'Website Redesign']);
        DB::table('project_user')->insert([
            ['organization_id' => $match->organization_id, 'project_id' => $match->id, 'user_id' => $alice->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $wrongName = Project::factory()->create(['name' => 'Mobile App v2']);
        DB::table('project_user')->insert([
            ['organization_id' => $wrongName->organization_id, 'project_id' => $wrongName->id, 'user_id' => $alice->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $wrongTab = Project::factory()->archived()->create(['name' => 'Website Archive']);
        DB::table('project_user')->insert([
            ['organization_id' => $wrongTab->organization_id, 'project_id' => $wrongTab->id, 'user_id' => $alice->id, 'created_at' => now(), 'updated_at' => now()],
        ]);
    });

    actingAs($owner)
        ->get(route('projects.index', [
            'organization' => $organization->slug,
            'members'      => [$alice->id],
            'tab'          => 'active',
            'search'       => 'Website',
        ]))
        ->assertOk()
        ->assertInertia(
            fn($page) => $page
                ->has('projects.data', 1)
                ->where('projects.data.0.name', 'Website Redesign')
        );
});

test('clearing filters returns the current tab to its full list', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function (): void {
        Project::factory()->create(['name' => 'Website Redesign']);
        Project::factory()->create(['name' => 'Mobile App v2']);
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(fn($page) => $page->has('projects.data', 2));
});

test('the projects list shows the product manager of each project', function (): void {
    $owner            = User::factory()->withOrganization()->create();
    $organization     = $owner->currentOrganization;
    $productManager   = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $nonManagerMember = activeMemberOf($organization);

    $organization->run(function () use ($organization, $productManager, $nonManagerMember): void {
        $managedProject = Project::factory()->create(['name' => 'Alpha']);
        attachToProject($organization, $managedProject, $nonManagerMember);
        attachToProject($organization, $managedProject, $productManager);

        attachToProject($organization, Project::factory()->create(['name' => 'Beta']), $nonManagerMember);
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertInertia(fn($page) => $page
            ->where('projects.data.0.managers', [['id' => $productManager->id, 'name' => $productManager->name, 'avatar' => $productManager->avatar]])
            ->where('projects.data.1.managers', [])
            ->missing('projects.data.0.createdAt'));
});

test('every product manager of a project is listed, earliest first', function (): void {
    $owner                  = User::factory()->withOrganization()->create();
    $organization           = $owner->currentOrganization;
    $laterAssignedManager   = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $earlierAssignedManager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);

    $organization->run(function () use ($organization, $laterAssignedManager, $earlierAssignedManager): void {
        $project = Project::factory()->create();
        attachToProject($organization, $project, $laterAssignedManager);
        $this->travelTo(now()->subDay(), fn() => attachToProject($organization, $project, $earlierAssignedManager));
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertInertia(fn($page) => $page
            ->where('projects.data.0.managers.0.id', $earlierAssignedManager->id)
            ->where('projects.data.0.managers.1.id', $laterAssignedManager->id)
            ->has('projects.data.0.managers', 2));
});

test('a deactivated product manager is not the project manager', function (): void {
    $owner              = User::factory()->withOrganization()->create();
    $organization       = $owner->currentOrganization;
    $deactivatedManager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $organization->users()->updateExistingPivot($deactivatedManager->id, ['deactivated_at' => now()]);

    $organization->run(fn() => attachToProject($organization, Project::factory()->create(), $deactivatedManager));

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertInertia(fn($page) => $page->where('projects.data.0.managers', []));
});

test('the projects list shows how many tasks of each project are done', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function (): void {
        $projectWithTasks = Project::factory()->create(['name' => 'Alpha']);
        Task::factory()->count(9)->create(['project_id' => $projectWithTasks->id]);
        Task::factory()->count(5)->completed()->create(['project_id' => $projectWithTasks->id, 'is_from_jira' => true]);

        Project::factory()->create(['name' => 'Beta']);

        Task::factory()->count(3)->create(['project_id' => Project::factory()->create(['name' => 'Gamma'])->id]);
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertInertia(fn($page) => $page
            ->where('projects.data.0.taskCount', 14)
            ->where('projects.data.0.doneTaskCount', 5)
            ->where('projects.data.0.progressPercent', 36)
            ->where('projects.data.1.taskCount', 0)
            ->where('projects.data.1.doneTaskCount', 0)
            ->where('projects.data.1.progressPercent', 0)
            ->where('projects.data.2.taskCount', 3)
            ->where('projects.data.2.doneTaskCount', 0));
});

test('the projects list runs the same number of queries for one or ten projects', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $seedProjects = function (int $count) use ($organization): void {
        $organization->run(function () use ($organization, $count): void {
            foreach (range(1, $count) as $_) {
                $project = Project::factory()->create();
                attachToProject($organization, $project, activeMemberOf($organization, DefaultOrganizationRoles::MANAGER));
                Task::factory()->completed()->create(['project_id' => $project->id]);
            }
        });
    };
    $visitProjectsList = fn() => capturedQueries(fn() => actingAs($owner)->get(route('projects.index', ['organization' => $organization->slug]))->assertOk());

    $seedProjects(1);
    $visitProjectsList();
    $queriesForOneProject = count($visitProjectsList());

    $seedProjects(9);

    expect($visitProjectsList())->toHaveCount($queriesForOneProject);
});

test('the manager filter lists only projects that person manages', function (): void {
    $owner               = User::factory()->withOrganization()->create();
    $organization        = $owner->currentOrganization;
    $productManager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $otherProductManager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);

    $organization->run(function () use ($organization, $productManager, $otherProductManager): void {
        attachToProject($organization, Project::factory()->create(['name' => 'Managed']), $productManager);
        attachToProject($organization, Project::factory()->create(['name' => 'Other managed']), $otherProductManager);

        $sharedProject = Project::factory()->create(['name' => 'Shared']);
        $this->travelTo(now()->subDay(), fn() => attachToProject($organization, $sharedProject, $otherProductManager));
        attachToProject($organization, $sharedProject, $productManager);

        attachToProject($organization, Project::factory()->archived()->create(['name' => 'Managed archived']), $productManager);
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug, 'manager' => $productManager->id]))
        ->assertInertia(fn($page) => $page
            ->where('filters.manager', (string) $productManager->id)
            ->where('projects.data', fn($projects) => collect($projects)->pluck('name')->all() === ['Managed', 'Managed archived', 'Shared'])
            ->where('counts', ['all' => 3, 'active' => 2, 'archived' => 1]));

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug, 'manager' => $productManager->id, 'tab' => 'archived']))
        ->assertInertia(fn($page) => $page->has('projects.data', 1)->where('projects.data.0.name', 'Managed archived'));

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug, 'manager' => $productManager->id, 'search' => 'Shar']))
        ->assertInertia(fn($page) => $page->has('projects.data', 1)->where('projects.data.0.name', 'Shared'));
});

test('the manager filter combines with the members filter', function (): void {
    $owner          = User::factory()->withOrganization()->create();
    $organization   = $owner->currentOrganization;
    $productManager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $teamMember     = activeMemberOf($organization);

    $organization->run(function () use ($organization, $productManager, $teamMember): void {
        $matchingProject = Project::factory()->create(['name' => 'Match']);
        attachToProject($organization, $matchingProject, $productManager);
        attachToProject($organization, $matchingProject, $teamMember);

        attachToProject($organization, Project::factory()->create(['name' => 'Without member']), $productManager);
        attachToProject($organization, Project::factory()->create(['name' => 'Without manager']), $teamMember);
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug, 'manager' => $productManager->id, 'members' => [$teamMember->id]]))
        ->assertInertia(fn($page) => $page->has('projects.data', 1)->where('projects.data.0.name', 'Match'));
});

test('a manager id that is not an active product manager is ignored', function (): void {
    $owner              = User::factory()->withOrganization()->create();
    $organization       = $owner->currentOrganization;
    $nonManagerMember   = activeMemberOf($organization);
    $deactivatedManager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $organization->users()->updateExistingPivot($deactivatedManager->id, ['deactivated_at' => now()]);

    $organization->run(function () use ($organization, $nonManagerMember): void {
        attachToProject($organization, Project::factory()->create(), $nonManagerMember);
        Project::factory()->create();
    });

    foreach ([$nonManagerMember->id, $deactivatedManager->id, 999999] as $managerId) {
        actingAs($owner)
            ->get(route('projects.index', ['organization' => $organization->slug, 'manager' => $managerId]))
            ->assertInertia(fn($page) => $page->where('filters.manager', null)->has('projects.data', 2));
    }

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug, 'manager' => 'john']))
        ->assertSessionHasErrors('manager');
});

test('the manager options list active product managers by name', function (): void {
    $owner              = User::factory()->withOrganization()->create();
    $organization       = $owner->currentOrganization;
    $zoe                = User::factory()->create(['name' => 'Zoe']);
    $adam               = User::factory()->create(['name' => 'Adam']);
    $deactivatedManager = User::factory()->create(['name' => 'Bea']);
    $nonManagerMember   = User::factory()->create(['name' => 'Carl']);

    foreach ([$zoe, $adam, $deactivatedManager] as $managerUser) {
        $organization->users()->attach($managerUser, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);
    }

    $organization->users()->attach($nonManagerMember, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $organization->users()->updateExistingPivot($deactivatedManager->id, ['deactivated_at' => now()]);

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertInertia(fn($page) => $page->where('managerOptions', [
            ['value' => (string) $adam->id, 'label' => 'Adam', 'avatar' => $adam->avatar],
            ['value' => (string) $zoe->id, 'label' => 'Zoe', 'avatar' => $zoe->avatar],
        ]));
});

test('pagination links keep the manager filter', function (): void {
    $owner          = User::factory()->withOrganization()->create();
    $organization   = $owner->currentOrganization;
    $productManager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);

    $organization->run(function () use ($organization, $productManager): void {
        foreach (range(1, 16) as $_) {
            attachToProject($organization, Project::factory()->create(), $productManager);
        }
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug, 'manager' => $productManager->id]))
        ->assertInertia(fn($page) => $page
            ->where('projects.total', 16)
            ->where('projects.next_page_url', fn(string $url) => str_contains($url, 'manager=' . $productManager->id)));
});

test('the projects list shows the uploaded icon of managers and members', function (): void {
    $owner          = User::factory()->withOrganization()->create();
    $organization   = $owner->currentOrganization;
    $productManager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    giveUploadedIcon($productManager);

    $organization->run(function () use ($organization, $productManager): void {
        attachToProject($organization, Project::factory()->create(['name' => 'Alpha']), $productManager);
    });

    $project = actingAs($owner)
        ->get(route('projects.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->viewData('page')['props']['projects']['data'][0];

    expectUploadedIcon($project['managers'][0]['avatar']);
    expectUploadedIcon($project['members'][0]['avatar']);
});
