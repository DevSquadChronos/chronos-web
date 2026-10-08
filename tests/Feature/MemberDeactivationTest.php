<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\OrganizationUserPermissionOverride;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use OwenIt\Auditing\Models\Audit;

use function Pest\Laravel\actingAs;

test('deactivating a membership stamps the moment it happened', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $membership = OrganizationUser::query()->forMember($organization, $member)->first();

    expect($membership->isDeactivated())->toBeFalse();

    $membership->deactivate();

    expect($membership->isDeactivated())->toBeTrue();
    expect($membership->deactivated_at)->not->toBeNull();
});

test('reactivating a membership clears the deactivation', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $membership = OrganizationUser::query()->forMember($organization, $member)->first();
    $membership->deactivate();

    $membership->reactivate();

    expect($membership->isDeactivated())->toBeFalse();
    expect($membership->deactivated_at)->toBeNull();
});

test('deactivating an already deactivated membership does not move the timestamp', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $membership = OrganizationUser::query()->forMember($organization, $member)->first();
    $membership->deactivate();
    $first = $membership->deactivated_at;

    $this->travel(1)->hours();

    $membership->deactivate();

    expect($membership->deactivated_at->equalTo($first))->toBeTrue();
});

test('reactivating an already active membership changes nothing', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $membership = OrganizationUser::query()->forMember($organization, $member)->first();

    $membership->reactivate();

    expect($membership->isDeactivated())->toBeFalse();
    expect($membership->deactivated_at)->toBeNull();
});

test('deactivating a membership leaves the role untouched', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $membership = OrganizationUser::query()->forMember($organization, $member)->first();

    $membership->deactivate();
    $membership->refresh();

    expect($membership->roleSlug())->toBe(DefaultOrganizationRoles::MANAGER);
});

test('the membership scopes separate active from deactivated', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $active = User::factory()->create();
    $organization->users()->attach($active, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $inactive = User::factory()->create();
    $organization->users()->attach($inactive, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $inactive)->first()->deactivate();

    $activeIds = OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->active()
        ->pluck('user_id');

    $deactivatedIds = OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->deactivated()
        ->pluck('user_id');

    expect($activeIds)->toContain($owner->id, $active->id)->not->toContain($inactive->id);
    expect($deactivatedIds)->toContain($inactive->id)->not->toContain($active->id);
});

test('an administrator with ManageMembers can deactivate a member', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $membership = OrganizationUser::query()->forMember($organization, $member)->first();

    expect($membership->isDeactivated())->toBeTrue();
});

test('a member without ManageMembers cannot deactivate anyone', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $actor = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($actor, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $target = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($target, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($actor)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $target->id]))
        ->assertForbidden();

    expect(OrganizationUser::query()->forMember($organization, $target)->first()->isDeactivated())->toBeFalse();
});

test('a member cannot deactivate themselves', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $actor = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($actor, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    actingAs($actor)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $actor->id]))
        ->assertForbidden();

    expect(OrganizationUser::query()->forMember($organization, $actor)->first()->isDeactivated())->toBeFalse();
});

test('an owner cannot be deactivated', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $actor = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($actor, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    actingAs($actor)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $owner->id]))
        ->assertForbidden();

    expect(OrganizationUser::query()->forMember($organization, $owner)->first()->isDeactivated())->toBeFalse();
});

test('a membership in another organization cannot be deactivated from this one', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $stranger = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $stranger->id]))
        ->assertNotFound();

    expect(OrganizationUser::query()->forMember($stranger->currentOrganization, $stranger)->first()->isDeactivated())->toBeFalse();
});

test('deactivating an already deactivated member reports success and changes nothing', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $member)->first()->deactivate();
    $first = OrganizationUser::query()->forMember($organization, $member)->first()->deactivated_at;

    $this->travel(1)->hours();

    actingAs($owner)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertRedirect();

    $membership = OrganizationUser::query()->forMember($organization, $member)->first();

    expect($membership->deactivated_at->equalTo($first))->toBeTrue();
});

test('an administrator with ManageMembers can reactivate a deactivated member', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $member)->first()->deactivate();

    actingAs($owner)
        ->post(route('members.reactivate', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(OrganizationUser::query()->forMember($organization, $member)->first()->isDeactivated())->toBeFalse();

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertOk();
});

test('a deactivate and reactivate cycle leaves the role and overrides exactly as they were', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    OrganizationUserPermissionOverride::query()->forceCreate([
        'organization_id' => $organization->id,
        'user_id'         => $member->id,
        'permission'      => OrganizationPermission::ManageProjects,
        'granted'         => true,
    ]);

    actingAs($owner)->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $member->id]));
    actingAs($owner)->post(route('members.reactivate', ['organization' => $organization->slug, 'user' => $member->id]));

    $membership = OrganizationUser::query()->forMember($organization, $member)->first();

    expect($membership->roleSlug())->toBe(DefaultOrganizationRoles::MANAGER);
    expect($member->refresh()->hasOrganizationPermission($organization, OrganizationPermission::ManageProjects))->toBeTrue();
});

test('a member without ManageMembers cannot reactivate anyone', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $actor = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($actor, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $target = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($target, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $target)->first()->deactivate();

    actingAs($actor)
        ->post(route('members.reactivate', ['organization' => $organization->slug, 'user' => $target->id]))
        ->assertForbidden();

    expect(OrganizationUser::query()->forMember($organization, $target)->first()->isDeactivated())->toBeTrue();
});

test('a membership in another organization cannot be reactivated from this one', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $stranger = User::factory()->withOrganization()->create();
    OrganizationUser::query()->forMember($stranger->currentOrganization, $stranger)->first();

    actingAs($owner)
        ->post(route('members.reactivate', ['organization' => $organization->slug, 'user' => $stranger->id]))
        ->assertNotFound();
});

test('reactivating an already active member reports success and changes nothing', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->post(route('members.reactivate', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertRedirect();

    expect(OrganizationUser::query()->forMember($organization, $member)->first()->isDeactivated())->toBeFalse();
});

test('deactivation leaves the task assignments intact', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $taskId = $organization->run(function () use ($member) {
        $project = Project::factory()->create();

        $task = Task::factory()->create(['project_id' => $project->id]);
        $task->syncAssignees([$member->id]);

        return $task->id;
    });

    actingAs($owner)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertRedirect();

    $task = $organization->run(fn() => Task::query()->find($taskId));

    expect($task)->not->toBeNull();
    expect($task->assigneeIds())->toBe([$member->id]);
});

test('deactivation leaves the project participation intact', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $projectId = $organization->run(function () use ($member) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return $project->id;
    });

    actingAs($owner)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertRedirect();

    $stillThere = $organization->run(
        fn() => DB::table('project_user')
            ->where('project_id', $projectId)
            ->where('user_id', $member->id)
            ->exists()
    );

    expect($stillThere)->toBeTrue();
});

test('deactivation is recorded in the audit trail', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $membership = OrganizationUser::query()->forMember($organization, $member)->first();

    actingAs($owner)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertRedirect();

    $audit = Audit::query()
        ->where('auditable_type', $membership->getMorphClass())
        ->where('auditable_id', $membership->id)
        ->where('event', 'updated')
        ->latest('id')
        ->first();

    expect($audit)->not->toBeNull();
    expect($audit->user_id)->toBe($owner->id);
    expect($audit->new_values)->toHaveKey('deactivated_at');
});

test('a deactivated member detail page still opens and reports the state', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $member)->first()->deactivate();

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('member.id', $member->id)
                ->where('member.deactivatedAt', fn($value) => $value !== null)
        );
});

test('deactivation leaves the permission overrides untouched', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUserPermissionOverride::query()->forceCreate([
        'organization_id' => $organization->id,
        'user_id'         => $member->id,
        'permission'      => OrganizationPermission::ManageProjects,
        'granted'         => true,
    ]);

    actingAs($owner)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertRedirect();

    $override = OrganizationUserPermissionOverride::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $member->id)
        ->first();

    expect($override)->not->toBeNull();
    expect($override->granted)->toBeTrue();
    expect(OrganizationUser::query()->forMember($organization, $member)->first()->roleSlug())
        ->toBe(DefaultOrganizationRoles::MEMBER);
});

test('the Owner role holds ManageMembers, which is what makes the last-administrator guard unnecessary', function () {
    $ownerPermissions = DefaultOrganizationRoles::definitions()[DefaultOrganizationRoles::OWNER]['permissions'];

    expect($ownerPermissions)->toContain(OrganizationPermission::ManageMembers);
});

test('an owner cannot have ManageMembers taken away by another member', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    actingAs($admin)
        ->patch(route('members.permissions.update', ['organization' => $organization->slug, 'user' => $owner->id]), [
            'permission' => OrganizationPermission::ManageMembers->value,
            'granted'    => false,
        ])
        ->assertForbidden();

    expect($owner->refresh()->hasOrganizationPermission($organization, OrganizationPermission::ManageMembers))->toBeTrue();
});

test('an owner cannot take ManageMembers away from themselves either', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->patch(route('members.permissions.update', ['organization' => $organization->slug, 'user' => $owner->id]), [
            'permission' => OrganizationPermission::ManageMembers->value,
            'granted'    => false,
        ])
        ->assertForbidden();

    expect($owner->refresh()->hasOrganizationPermission($organization, OrganizationPermission::ManageMembers))->toBeTrue();
});

test('a deactivated member is signed out and sent to the login screen', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertOk();

    OrganizationUser::query()->forMember($organization, $member)->first()->deactivate();

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('a stranger still gets a not found response, so deactivation does not leak which organizations exist', function () {
    $user  = User::factory()->withOrganization()->create();
    $other = Organization::factory()->create();

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $other->slug]))
        ->assertNotFound();

    $this->assertAuthenticatedAs($user);
});

test('a member deactivated in one organization keeps the others', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $other = Organization::factory()->create();

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $other->users()->attach($member, ['role_id' => $other->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $member)->first()->deactivate();

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertRedirect($other->dashboardUrl());

    $this->assertAuthenticatedAs($member);

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $other->slug]))
        ->assertOk();
});

test('a deactivated organization disappears from the switcher', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $other = Organization::factory()->create();

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $other->users()->attach($member, ['role_id' => $other->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $member)->first()->deactivate();

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $other->slug]))
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('organizations', fn($organizations) => collect($organizations)->pluck('id')->doesntContain($organization->id))
        );
});

test('a member deactivated in their current organization lands on one they still belong to', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $other = Organization::factory()->create();

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $other->users()->attach($member, ['role_id' => $other->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $member)->first()->deactivate();

    actingAs($member)
        ->get(route('home'))
        ->assertRedirect($other->dashboardUrl());
});

test('a member deactivated in their only organization lands on onboarding', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $member)->first()->deactivate();

    actingAs($member)
        ->get(route('home'))
        ->assertRedirect(route('onboarding.organization.create'));
});

test('a deactivated member cannot be invited back in, because reactivation is the way back', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $gone = User::factory()->create([
        'current_organization_id' => $organization->id,
        'email'                   => 'gone@example.com',
    ]);
    $organization->users()->attach($gone, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $gone)->first()->deactivate();

    actingAs($owner)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails' => ['gone@example.com'],
            'role'   => DefaultOrganizationRoles::MEMBER,
        ])
        ->assertSessionHasErrors('emails.0');

    expect(OrganizationUser::query()->forMember($organization, $gone)->first()->isDeactivated())->toBeTrue();
});
