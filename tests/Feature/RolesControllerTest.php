<?php

declare(strict_types = 1);

use App\Actions\Roles\DeleteRole;
use App\Enums\OrganizationPermission;
use App\Jobs\RefreshRolePermissionsJob;
use App\Jobs\RefreshUsersPermissions;
use App\Models\OrganizationAllowedDomain;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationUser;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('a user with ManageRoles can create a custom role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('roles.store', ['organization' => $organization->slug]), [
            'name'        => 'Team Lead',
            'permissions' => [OrganizationPermission::ManageProjects->value],
        ])
        ->assertRedirect();

    $role = $organization->run(
        fn() => Role::query()->where('name', 'Team Lead')->firstOrFail()
    );

    expect($role->hasPermission(OrganizationPermission::ManageProjects))->toBeTrue();
});

test('a failed permission insert leaves no half-created role behind', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    RolePermission::creating(fn() => throw new RuntimeException('Permission storage unavailable.'));

    $this->withoutExceptionHandling();

    expect(fn() => actingAs($owner)->post(route('roles.store', ['organization' => $organization->slug]), [
        'name'        => 'Team Lead',
        'permissions' => [OrganizationPermission::ManageProjects->value],
    ]))->toThrow(RuntimeException::class, 'Permission storage unavailable.')
        ->and($organization->run(fn() => Role::query()->where('name', 'Team Lead')->exists()))->toBeFalse();
});

test('a repeated permission is rejected when creating a role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('roles.store', ['organization' => $organization->slug]), [
            'name'        => 'Team Lead',
            'permissions' => [
                OrganizationPermission::ManageProjects->value,
                OrganizationPermission::ManageProjects->value,
            ],
        ])
        ->assertSessionHasErrors(['permissions.0', 'permissions.1']);

    expect($organization->run(fn() => Role::query()->where('name', 'Team Lead')->exists()))->toBeFalse();
});

test('an unknown permission value is rejected when creating a role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('roles.store', ['organization' => $organization->slug]), [
            'name'        => 'Team Lead',
            'permissions' => [OrganizationPermission::ManageProjects->value, 'view every screencast'],
        ])
        ->assertSessionHasErrors('permissions.1')
        ->assertSessionDoesntHaveErrors('permissions.0');

    expect($organization->run(fn() => Role::query()->where('name', 'Team Lead')->exists()))->toBeFalse();
});

test('a user without ManageRoles cannot create a custom role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($member)
        ->post(route('roles.store', ['organization' => $organization->slug]), [
            'name'        => 'Team Lead',
            'permissions' => [OrganizationPermission::ManageProjects->value],
        ])
        ->assertForbidden();

    $roleExists = $organization->run(
        fn() => Role::query()->where('name', 'Team Lead')->exists()
    );

    expect($roleExists)->toBeFalse();
});

test('a user with ManageRoles can rename a non-owner role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail()
    );

    actingAs($owner)
        ->patch(route('roles.update', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]), [
            'name' => 'Team Member',
        ])
        ->assertRedirect();

    $name = $organization->run(
        fn() => Role::query()->findOrFail($role->id)->name
    );

    expect($name)->toBe('Team Member');
});

test('a user without ManageRoles cannot rename a role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail()
    );

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($member)
        ->patch(route('roles.update', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]), [
            'name' => 'Team Member',
        ])
        ->assertForbidden();
});

test('the owner role cannot be renamed even by a user with ManageRoles', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    $ownerRole = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::OWNER)->firstOrFail()
    );

    actingAs($admin)
        ->patch(route('roles.update', [
            'organization' => $organization->slug,
            'role'         => $ownerRole->id,
        ]), [
            'name' => 'Renamed Owner',
        ])
        ->assertForbidden();
});

test('a user with ManageRoles can grant a permission to a non-owner role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail()
    );

    actingAs($owner)
        ->patch(route('roles.permissions.update', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]), [
            'permission' => OrganizationPermission::ManageProjects->value,
            'granted'    => true,
        ])
        ->assertRedirect();

    $hasPermission = $organization->run(
        fn() => Role::query()->findOrFail($role->id)->hasPermission(OrganizationPermission::ManageProjects)
    );

    expect($hasPermission)->toBeTrue();
});

test('a user with ManageRoles can revoke a permission from a non-owner role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::MANAGER)->firstOrFail()
    );

    actingAs($owner)
        ->patch(route('roles.permissions.update', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]), [
            'permission' => OrganizationPermission::ManageMembers->value,
            'granted'    => false,
        ])
        ->assertRedirect();

    $hasPermission = $organization->run(
        fn() => Role::query()->findOrFail($role->id)->hasPermission(OrganizationPermission::ManageMembers)
    );

    expect($hasPermission)->toBeFalse();
});

test('the workspace admin role cannot be granted the user or team dashboard', function (OrganizationPermission $permission): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::ADMIN)->firstOrFail()
    );

    actingAs($owner)
        ->patch(route('roles.permissions.update', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]), [
            'permission' => $permission->value,
            'granted'    => true,
        ])
        ->assertSessionHasErrors('permission');

    $hasPermission = $organization->run(
        fn() => Role::query()->findOrFail($role->id)->hasPermission($permission)
    );

    expect($hasPermission)->toBeFalse();
})->with([
    'user dashboard' => OrganizationPermission::ViewUserDashboard,
    'team dashboard' => OrganizationPermission::ViewTeamDashboard,
]);

test('the workspace admin role cannot lose the admin dashboard', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::ADMIN)->firstOrFail()
    );

    actingAs($owner)
        ->patch(route('roles.permissions.update', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]), [
            'permission' => OrganizationPermission::ViewAdminDashboard->value,
            'granted'    => false,
        ])
        ->assertSessionHasErrors('permission');

    $hasPermission = $organization->run(
        fn() => Role::query()->findOrFail($role->id)->hasPermission(OrganizationPermission::ViewAdminDashboard)
    );

    expect($hasPermission)->toBeTrue();
});

test('the admin dashboard can still be taken from roles below the workspace admin', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(function () {
        $role = Role::query()->where('slug', DefaultOrganizationRoles::MANAGER)->firstOrFail();
        $role->rolePermissions()->create(['permission' => OrganizationPermission::ViewAdminDashboard->value]);

        return $role;
    });

    actingAs($owner)
        ->patch(route('roles.permissions.update', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]), [
            'permission' => OrganizationPermission::ViewAdminDashboard->value,
            'granted'    => false,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $hasPermission = $organization->run(
        fn() => Role::query()->findOrFail($role->id)->hasPermission(OrganizationPermission::ViewAdminDashboard)
    );

    expect($hasPermission)->toBeFalse();
});

test('the user and team dashboards can still be granted to roles below the workspace admin', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail()
    );

    actingAs($owner)
        ->patch(route('roles.permissions.update', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]), [
            'permission' => OrganizationPermission::ViewTeamDashboard->value,
            'granted'    => true,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $hasPermission = $organization->run(
        fn() => Role::query()->findOrFail($role->id)->hasPermission(OrganizationPermission::ViewTeamDashboard)
    );

    expect($hasPermission)->toBeTrue();
});

test('granting a permission dispatches a job to refresh cached permissions for members with that role', function (): void {
    Queue::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail()
    );

    actingAs($owner)
        ->patch(route('roles.permissions.update', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]), [
            'permission' => OrganizationPermission::ManageProjects->value,
            'granted'    => true,
        ])
        ->assertRedirect();

    Queue::assertPushed(
        fn(RefreshRolePermissionsJob $job) => $job->organization->is($organization) && $job->roleId === $role->id
    );
});

test('a user without ManageRoles cannot update role permissions', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail()
    );

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($member)
        ->patch(route('roles.permissions.update', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]), [
            'permission' => OrganizationPermission::ManageProjects->value,
            'granted'    => true,
        ])
        ->assertForbidden();

    $hasPermission = $organization->run(
        fn() => Role::query()->findOrFail($role->id)->hasPermission(OrganizationPermission::ManageProjects)
    );

    expect($hasPermission)->toBeFalse();
});

test('the owner role permissions cannot be changed even by a user with ManageRoles', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    $ownerRole = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::OWNER)->firstOrFail()
    );

    actingAs($admin)
        ->patch(route('roles.permissions.update', [
            'organization' => $organization->slug,
            'role'         => $ownerRole->id,
        ]), [
            'permission' => OrganizationPermission::ManageProjects->value,
            'granted'    => false,
        ])
        ->assertForbidden();

    $hasPermission = $organization->run(
        fn() => Role::query()->findOrFail($ownerRole->id)->hasPermission(OrganizationPermission::ManageProjects)
    );

    expect($hasPermission)->toBeTrue();
});

test('a user with ManageRoles can delete a custom role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::create(['name' => 'Team Lead', 'slug' => Role::generateUniqueSlug('Team Lead')])
    );

    actingAs($owner)
        ->delete(route('roles.destroy', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]))
        ->assertRedirect();

    $roleExists = $organization->run(fn() => Role::query()->whereKey($role->id)->exists());

    expect($roleExists)->toBeFalse();
});

test('none of the default roles can be deleted', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    foreach (DefaultOrganizationRoles::builtIn() as $slug) {
        $role = $organization->run(fn() => Role::query()->where('slug', $slug)->firstOrFail());

        actingAs($owner)
            ->delete(route('roles.destroy', [
                'organization' => $organization->slug,
                'role'         => $role->id,
            ]))
            ->assertForbidden();

        $roleExists = $organization->run(fn() => Role::query()->whereKey($role->id)->exists());

        expect($roleExists)->toBeTrue();
    }
});

test('a user without ManageRoles cannot delete a custom role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::create(['name' => 'Team Lead', 'slug' => Role::generateUniqueSlug('Team Lead')])
    );

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($member)
        ->delete(route('roles.destroy', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]))
        ->assertForbidden();

    $roleExists = $organization->run(fn() => Role::query()->whereKey($role->id)->exists());

    expect($roleExists)->toBeTrue();
});

test('deleting a role reassigns its members to the default member role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::create(['name' => 'Team Lead', 'slug' => Role::generateUniqueSlug('Team Lead')])
    );

    $teamLead = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($teamLead, ['role_id' => $organization->roleIdFor($role->slug)]);

    actingAs($owner)
        ->delete(route('roles.destroy', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]))
        ->assertRedirect();

    $membership = OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $teamLead->id)
        ->firstOrFail();

    expect($membership->roleSlug())->toBe(DefaultOrganizationRoles::MEMBER);
});

test('deleting a role moves its pending invitations to the default member role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::create(['name' => 'Team Lead', 'slug' => Role::generateUniqueSlug('Team Lead')])
    );

    $pendingInvitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'role'            => $role->slug,
        'invited_by'      => $owner->id,
    ]);

    $acceptedInvitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'role'            => $role->slug,
        'invited_by'      => $owner->id,
        'accepted_at'     => now(),
    ]);

    actingAs($owner)
        ->delete(route('roles.destroy', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]))
        ->assertRedirect();

    expect($pendingInvitation->fresh()->role)->toBe(DefaultOrganizationRoles::MEMBER)
        ->and($acceptedInvitation->fresh()->role)->toBe($role->slug);
});

test('deleting a role moves the allowed domains that default to it to the default member role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::create(['name' => 'Team Lead', 'slug' => Role::generateUniqueSlug('Team Lead')])
    );

    $allowedDomain = OrganizationAllowedDomain::factory()->create([
        'organization_id' => $organization->id,
        'default_role'    => $role->slug,
        'created_by'      => $owner->id,
    ]);

    actingAs($owner)
        ->delete(route('roles.destroy', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]))
        ->assertRedirect();

    expect($allowedDomain->fresh()->default_role)->toBe(DefaultOrganizationRoles::MEMBER);
});

test('deleting a role dispatches a job to refresh cached permissions for its previously assigned members', function (): void {
    Queue::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::create(['name' => 'Team Lead', 'slug' => Role::generateUniqueSlug('Team Lead')])
    );

    $teamLead = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($teamLead, ['role_id' => $organization->roleIdFor($role->slug)]);

    $organization->run(fn() => app(DeleteRole::class)->handle($organization, $role));

    Queue::assertPushed(
        fn(RefreshUsersPermissions $job) => $job->organization->is($organization)
            && $job->userIds->contains($teamLead->id)
    );
});

test('deleting a role with no members does not dispatch a permissions refresh job', function (): void {
    Queue::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::create(['name' => 'Unused Role', 'slug' => Role::generateUniqueSlug('Unused Role')])
    );

    $organization->run(fn() => app(DeleteRole::class)->handle($organization, $role));

    Queue::assertNotPushed(RefreshUsersPermissions::class);
});

/**
 * Custom role slugs are always unique (random suffix per Role::generateUniqueSlug()),
 * so two organizations can never share one — this only reachable via a shared, literal
 * slug like the default roles, which are no longer deletable at all. Kept as a direct
 * unit-style check on the action so the organization_id scoping in
 * DeleteRole::handle() stays covered even though the HTTP layer can no longer trigger
 * a cross-organization collision.
 */
test('deleting a role only reassigns members within the same organization', function (): void {
    $ownerA        = User::factory()->withOrganization()->create();
    $organizationA = $ownerA->currentOrganization;

    $ownerB        = User::factory()->withOrganization()->create();
    $organizationB = $ownerB->currentOrganization;

    $sharedSlug = 'shared-slug';

    $roleA = $organizationA->run(fn() => Role::create(['name' => 'Team Lead', 'slug' => $sharedSlug]));
    $organizationB->run(fn() => Role::create(['name' => 'Team Lead', 'slug' => $sharedSlug]));

    $memberA = User::factory()->create(['current_organization_id' => $organizationA->id]);
    $organizationA->users()->attach($memberA, ['role_id' => $organizationA->roleIdFor($sharedSlug)]);

    $memberB = User::factory()->create(['current_organization_id' => $organizationB->id]);
    $organizationB->users()->attach($memberB, ['role_id' => $organizationB->roleIdFor($sharedSlug)]);

    $organizationA->run(fn() => app(DeleteRole::class)->handle($organizationA, $roleA));

    $membershipA = OrganizationUser::query()
        ->where('organization_id', $organizationA->id)
        ->where('user_id', $memberA->id)
        ->firstOrFail();

    $membershipB = OrganizationUser::query()
        ->where('organization_id', $organizationB->id)
        ->where('user_id', $memberB->id)
        ->firstOrFail();

    expect($membershipA->roleSlug())->toBe(DefaultOrganizationRoles::MEMBER)
        ->and($membershipB->roleSlug())->toBe($sharedSlug);
});

test('a role name must be unique within the organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('roles.store', ['organization' => $organization->slug]), [
            'name'        => 'Team Lead',
            'permissions' => [],
        ])
        ->assertRedirect();

    actingAs($owner)
        ->post(route('roles.store', ['organization' => $organization->slug]), [
            'name'        => 'Team Lead',
            'permissions' => [],
        ])
        ->assertSessionHasErrors('name');

    expect($organization->run(fn() => Role::query()->where('name', 'Team Lead')->count()))->toBe(1);
});

test('a unique role name can still be created', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('roles.store', ['organization' => $organization->slug]), [
            'name'        => 'Team Lead',
            'permissions' => [],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($organization->run(fn() => Role::query()->where('name', 'Team Lead')->exists()))->toBeTrue();
});

test('renaming a role to an existing name is rejected', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $memberRole   = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail()
    );

    actingAs($owner)
        ->patch(route('roles.update', [
            'organization' => $organization->slug,
            'role'         => $memberRole->id,
        ]), ['name' => 'Product Manager'])
        ->assertSessionHasErrors('name');

    $name = $organization->run(fn() => Role::query()->findOrFail($memberRole->id)->name);

    expect($name)->not->toBe('Product Manager');
});

test('a role name longer than 50 characters is rejected on create', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('roles.store', ['organization' => $organization->slug]), [
            'name'        => str_repeat('a', 51),
            'permissions' => [],
        ])
        ->assertSessionHasErrors('name');

    expect($organization->run(fn() => Role::query()->where('name', str_repeat('a', 51))->exists()))->toBeFalse();
});

test('a role name longer than 50 characters is rejected on rename', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $memberRole   = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail()
    );

    actingAs($owner)
        ->patch(route('roles.update', [
            'organization' => $organization->slug,
            'role'         => $memberRole->id,
        ]), ['name' => str_repeat('a', 51)])
        ->assertSessionHasErrors('name');

    $name = $organization->run(fn() => Role::query()->findOrFail($memberRole->id)->name);

    expect($name)->not->toBe(str_repeat('a', 51));
});

test('a role can be renamed to its own unchanged name without a uniqueness error', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $memberRole   = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail()
    );

    actingAs($owner)
        ->patch(route('roles.update', [
            'organization' => $organization->slug,
            'role'         => $memberRole->id,
        ]), ['name' => $memberRole->name])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
});

test('the view team screencasts permission can be granted to and revoked from a role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail()
    );

    $hasPermission = fn() => $organization->run(
        fn() => Role::query()->findOrFail($role->id)->hasPermission(OrganizationPermission::ViewTeamScreencasts)
    );

    foreach ([true, false] as $granted) {
        actingAs($owner)
            ->patch(route('roles.permissions.update', [
                'organization' => $organization->slug,
                'role'         => $role->id,
            ]), [
                'permission' => OrganizationPermission::ViewTeamScreencasts->value,
                'granted'    => $granted,
            ])
            ->assertRedirect();

        expect($hasPermission())->toBe($granted);
    }
});

test('a user with ManageMembers but not ManageRoles cannot toggle view team screencasts', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail()
    );

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    actingAs($manager)
        ->patch(route('roles.permissions.update', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]), [
            'permission' => OrganizationPermission::ViewTeamScreencasts->value,
            'granted'    => true,
        ])
        ->assertForbidden();

    $hasPermission = $organization->run(
        fn() => Role::query()->findOrFail($role->id)->hasPermission(OrganizationPermission::ViewTeamScreencasts)
    );

    expect($hasPermission)->toBeFalse();
});

test('the owner role cannot lose view team screencasts', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    $ownerRole = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::OWNER)->firstOrFail()
    );

    actingAs($admin)
        ->patch(route('roles.permissions.update', [
            'organization' => $organization->slug,
            'role'         => $ownerRole->id,
        ]), [
            'permission' => OrganizationPermission::ViewTeamScreencasts->value,
            'granted'    => false,
        ])
        ->assertForbidden();

    $hasPermission = $organization->run(
        fn() => Role::query()->findOrFail($ownerRole->id)->hasPermission(OrganizationPermission::ViewTeamScreencasts)
    );

    expect($hasPermission)->toBeTrue();
});

test('an unknown permission value is rejected when updating role permissions', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(
        fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail()
    );

    actingAs($owner)
        ->patch(route('roles.permissions.update', [
            'organization' => $organization->slug,
            'role'         => $role->id,
        ]), [
            'permission' => 'view every screencast',
            'granted'    => true,
        ])
        ->assertSessionHasErrors('permission');
});

test('the roles page lists view team screencasts with a locked owner and the default roles holding it', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(route('roles.index', ['organization' => $owner->currentOrganization->slug]))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->where(
                    'permissions',
                    fn($permissions) => collect($permissions)->contains(
                        fn($permission) => $permission['key'] === OrganizationPermission::ViewTeamScreencasts->value
                            && $permission['label'] === 'View team screencasts'
                            && $permission['description'] !== ''
                    )
                )
                ->where('roles', function ($roles) {
                    $key       = OrganizationPermission::ViewTeamScreencasts->value;
                    $bySlug    = collect($roles)->keyBy('value');
                    $ownerRole = $bySlug[DefaultOrganizationRoles::OWNER];

                    return $ownerRole['isLocked'] === true
                        && $ownerRole['permissions'][$key] === true
                        && $bySlug[DefaultOrganizationRoles::ADMIN]['permissions'][$key] === true
                        && $bySlug[DefaultOrganizationRoles::MANAGER]['permissions'][$key] === true
                        && $bySlug[DefaultOrganizationRoles::MEMBER]['permissions'][$key] === false;
                })
        );
});

test('a custom role can be created with the view team screencasts permission', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('roles.store', ['organization' => $organization->slug]), [
            'name'        => 'Screencast Reviewer',
            'permissions' => [OrganizationPermission::ViewTeamScreencasts->value],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $role = $organization->run(
        fn() => Role::query()->where('name', 'Screencast Reviewer')->firstOrFail()
    );

    expect($role->hasPermission(OrganizationPermission::ViewTeamScreencasts))->toBeTrue();
});

test('deleting a role only moves invitations and allowed domains within the same organization', function (): void {
    $ownerA        = User::factory()->withOrganization()->create();
    $organizationA = $ownerA->currentOrganization;

    $ownerB        = User::factory()->withOrganization()->create();
    $organizationB = $ownerB->currentOrganization;

    $sharedSlug = 'shared-slug';

    $roleA = $organizationA->run(fn() => Role::create(['name' => 'Team Lead', 'slug' => $sharedSlug]));
    $organizationB->run(fn() => Role::create(['name' => 'Team Lead', 'slug' => $sharedSlug]));

    $invitationB = OrganizationInvitation::factory()->create([
        'organization_id' => $organizationB->id,
        'role'            => $sharedSlug,
        'invited_by'      => $ownerB->id,
    ]);

    $allowedDomainB = OrganizationAllowedDomain::factory()->create([
        'organization_id' => $organizationB->id,
        'default_role'    => $sharedSlug,
        'created_by'      => $ownerB->id,
    ]);

    $organizationA->run(fn() => app(DeleteRole::class)->handle($organizationA, $roleA));

    expect($invitationB->fresh()->role)->toBe($sharedSlug)
        ->and($allowedDomainB->fresh()->default_role)->toBe($sharedSlug);
});
