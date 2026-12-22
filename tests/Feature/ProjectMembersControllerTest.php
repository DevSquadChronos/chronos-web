<?php

declare(strict_types = 1);

use App\Models\OrganizationUser;
use App\Models\Project;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

test('a user with ManageProjects can add one or more existing workspace members to a project', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $memberA = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($memberA, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $memberB = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($memberB, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(route('projects.members.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'user_ids' => [$memberA->id, $memberB->id],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $memberIds = $organization->run(
        fn() => DB::table('project_user')->where('project_id', $project->id)->pluck('user_id')
    );

    expect($memberIds->all())->toEqualCanonicalizing([$memberA->id, $memberB->id]);
});

test('adding members does not require ManageMembers, only ManageProjects', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]); // has ManageMembers, not ManageProjects

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]); // has ManageProjects

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($manager)
        ->post(route('projects.members.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'user_ids' => [$member->id],
        ])
        ->assertForbidden();

    actingAs($admin)
        ->post(route('projects.members.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'user_ids' => [$member->id],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
});

test('a user id that is not a workspace member is rejected', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $outsider = User::factory()->create();

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(route('projects.members.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'user_ids' => [$outsider->id],
        ])
        ->assertSessionHasErrors('user_ids');

    $memberIds = $organization->run(
        fn() => DB::table('project_user')->where('project_id', $project->id)->pluck('user_id')
    );

    expect($memberIds)->toBeEmpty();
});

test('re-adding a member already on the project is a no-op', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $project = $organization->run(function () use ($member) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return $project;
    });

    actingAs($owner)
        ->post(route('projects.members.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'user_ids' => [$member->id],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $memberIds = $organization->run(
        fn() => DB::table('project_user')->where('project_id', $project->id)->pluck('user_id')
    );

    expect($memberIds->all())->toBe([$member->id]);
});

test('a member can belong to multiple projects simultaneously', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    [$projectA, $projectB] = $organization->run(fn() => [
        Project::factory()->create(['name' => 'Project A']),
        Project::factory()->create(['name' => 'Project B']),
    ]);

    actingAs($owner)
        ->post(route('projects.members.store', ['organization' => $organization->slug, 'project' => $projectA->id]), [
            'user_ids' => [$member->id],
        ])
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->post(route('projects.members.store', ['organization' => $organization->slug, 'project' => $projectB->id]), [
            'user_ids' => [$member->id],
        ])
        ->assertSessionHasNoErrors();

    $projectCount = $organization->run(
        fn() => DB::table('project_user')->where('user_id', $member->id)->count()
    );

    expect($projectCount)->toBe(2);
});

test('a user with ManageProjects can remove a member from a project', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $project = $organization->run(function () use ($member) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return $project;
    });

    actingAs($owner)
        ->delete(route('projects.members.destroy', [
            'organization' => $organization->slug,
            'project'      => $project->id,
            'user'         => $member->id,
        ]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $memberIds = $organization->run(
        fn() => DB::table('project_user')->where('project_id', $project->id)->pluck('user_id')
    );

    expect($memberIds)->toBeEmpty();
});

test('removing a member does not require ManageMembers, only ManageProjects', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]); // has ManageMembers, not ManageProjects

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $project = $organization->run(function () use ($member) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return $project;
    });

    actingAs($manager)
        ->delete(route('projects.members.destroy', [
            'organization' => $organization->slug,
            'project'      => $project->id,
            'user'         => $member->id,
        ]))
        ->assertForbidden();

    $memberIds = $organization->run(
        fn() => DB::table('project_user')->where('project_id', $project->id)->pluck('user_id')
    );

    expect($memberIds->all())->toBe([$member->id]);
});

test('removing a member from one project does not affect their membership on another', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    [$projectA, $projectB] = $organization->run(function () use ($member) {
        $projectA = Project::factory()->create(['name' => 'Project A']);
        $projectB = Project::factory()->create(['name' => 'Project B']);

        DB::table('project_user')->insert([
            ['organization_id' => $projectA->organization_id, 'project_id' => $projectA->id, 'user_id' => $member->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $projectB->organization_id, 'project_id' => $projectB->id, 'user_id' => $member->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        return [$projectA, $projectB];
    });

    actingAs($owner)
        ->delete(route('projects.members.destroy', [
            'organization' => $organization->slug,
            'project'      => $projectA->id,
            'user'         => $member->id,
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($projectA, $projectB, $member): void {
        expect(DB::table('project_user')->where('project_id', $projectA->id)->where('user_id', $member->id)->exists())->toBeFalse()
            ->and(DB::table('project_user')->where('project_id', $projectB->id)->where('user_id', $member->id)->exists())->toBeTrue();
    });
});

test('removing a member who is not on the project is a no-op', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->delete(route('projects.members.destroy', [
            'organization' => $organization->slug,
            'project'      => $project->id,
            'user'         => $member->id,
        ]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();
});

test('a deactivated member cannot be added to a project', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $gone = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($gone, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $gone)->first()->deactivate();

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(route('projects.members.store', ['organization' => $organization->slug, 'project' => $project->id]), [
            'user_ids' => [$gone->id],
        ])
        ->assertSessionHasErrors('user_ids');

    $linked = $organization->run(
        fn() => DB::table('project_user')->where('project_id', $project->id)->where('user_id', $gone->id)->exists()
    );

    expect($linked)->toBeFalse();
});

test('adding nobody to a project is refused', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $project      = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(route('projects.members.store', ['organization' => $organization->slug, 'project' => $project->id]), ['user_ids' => []])
        ->assertSessionHasErrors('user_ids');
});
