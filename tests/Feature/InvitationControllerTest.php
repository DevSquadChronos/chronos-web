<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Role;
use App\Models\User;
use App\Notifications\OrganizationInvitationReceived;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;

test('a user with ManageMembers can invite one or more emails to an existing role', function (): void {
    Notification::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails' => ['a@example.com', 'b@example.com'],
            'role'   => DefaultOrganizationRoles::MANAGER,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $invitations = OrganizationInvitation::query()->where('organization_id', $organization->id)->get();

    expect($invitations)->toHaveCount(2)
        ->and($invitations->pluck('role')->unique()->all())->toBe([DefaultOrganizationRoles::MANAGER]);

    Notification::assertSentOnDemand(
        OrganizationInvitationReceived::class,
        fn($notification, $channels, $notifiable) => in_array($notifiable->routes['mail'], ['a@example.com', 'b@example.com'], true)
    );
});

test('the custom placeholder is not a valid invite role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails'      => ['a@example.com'],
            'role'        => 'custom',
            'permissions' => ['manage members'],
        ])
        ->assertSessionHasErrors('role');

    expect(OrganizationInvitation::query()->count())->toBe(0);
});

test('inviting an email that is already a member is rejected', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id, 'email' => 'existing@example.com']);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails' => ['existing@example.com'],
            'role'   => DefaultOrganizationRoles::MEMBER,
        ])
        ->assertSessionHasErrors(['emails.0']);

    expect(OrganizationInvitation::query()->count())->toBe(0);
});

test('inviting an email with an existing pending invitation is rejected', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'pending@example.com',
        'expires_at'      => now()->addDay(),
    ]);

    actingAs($owner)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails' => ['pending@example.com'],
            'role'   => DefaultOrganizationRoles::MEMBER,
        ])
        ->assertSessionHasErrors(['emails.0']);

    expect(OrganizationInvitation::query()->count())->toBe(1);
});

test('inviting someone as Owner is rejected', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails' => ['a@example.com'],
            'role'   => DefaultOrganizationRoles::OWNER,
        ])
        ->assertSessionHasErrors(['role']);

    expect(OrganizationInvitation::query()->count())->toBe(0);
});

test('a user without ManageMembers cannot invite', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($member)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails' => ['someone@example.com'],
            'role'   => DefaultOrganizationRoles::MEMBER,
        ])
        ->assertForbidden();
});

/** @return array{0: User, 1: Organization} */
function inviterWithRole(string $slug): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $inviter = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($inviter, ['role_id' => $organization->roleIdFor($slug)]);

    return [$inviter, $organization];
}

function customInviteRole(Organization $organization, OrganizationPermission ...$permissions): string
{
    return $organization->run(fn() => Role::factory()->withPermissions(...$permissions)->create()->slug);
}

test('a manager cannot invite someone to a role with permissions the manager does not have', function (Closure $role): void {
    Notification::fake();

    [$manager, $organization] = inviterWithRole(DefaultOrganizationRoles::MANAGER);

    actingAs($manager)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails' => ['a@example.com'],
            'role'   => $role($organization),
        ])
        ->assertSessionHasErrors(['role' => 'You cannot invite someone to a role with permissions you do not have.']);

    expect(OrganizationInvitation::query()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'workspace admin'                      => fn(Organization $organization) => DefaultOrganizationRoles::ADMIN,
    'custom role with an extra permission' => fn(Organization $organization) => customInviteRole($organization, OrganizationPermission::ManageMembers, OrganizationPermission::ManageProjects),
]);

test('a manager can invite someone to a role within the manager permissions', function (Closure $role): void {
    Notification::fake();

    [$manager, $organization] = inviterWithRole(DefaultOrganizationRoles::MANAGER);
    $slug                     = $role($organization);

    actingAs($manager)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails' => ['a@example.com'],
            'role'   => $slug,
        ])
        ->assertSessionHasNoErrors();

    expect(OrganizationInvitation::query()->sole()->role)->toBe($slug);
})->with([
    'developer'                                => fn(Organization $organization) => DefaultOrganizationRoles::MEMBER,
    'product manager'                          => fn(Organization $organization) => DefaultOrganizationRoles::MANAGER,
    'custom role with a subset of permissions' => fn(Organization $organization) => customInviteRole($organization, OrganizationPermission::ManageMembers),
]);

test('a workspace admin can invite a product manager despite not holding the dashboard views', function (): void {
    Notification::fake();

    [$admin, $organization] = inviterWithRole(DefaultOrganizationRoles::ADMIN);

    actingAs($admin)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails' => ['a@example.com'],
            'role'   => DefaultOrganizationRoles::MANAGER,
        ])
        ->assertSessionHasNoErrors();

    expect(OrganizationInvitation::query()->sole()->role)->toBe(DefaultOrganizationRoles::MANAGER);
});

test('an inviter who sees the admin dashboard can invite roles that see the team or user dashboard', function (Closure $role): void {
    Notification::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $inviterRole = customInviteRole($organization, OrganizationPermission::ManageMembers, OrganizationPermission::ViewAdminDashboard);
    $inviter     = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($inviter, ['role_id' => $organization->roleIdFor($inviterRole)]);

    $slug = $role($organization);

    actingAs($inviter)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails' => ['a@example.com'],
            'role'   => $slug,
        ])
        ->assertSessionHasNoErrors();

    expect(OrganizationInvitation::query()->sole()->role)->toBe($slug);
})->with([
    'developer'                             => fn(Organization $organization) => DefaultOrganizationRoles::MEMBER,
    'custom role seeing the team dashboard' => fn(Organization $organization) => customInviteRole($organization, OrganizationPermission::ManageMembers, OrganizationPermission::ViewTeamDashboard),
]);
