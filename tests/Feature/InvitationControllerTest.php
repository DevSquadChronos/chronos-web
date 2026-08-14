<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\OrganizationInvitation;
use App\Models\Role;
use App\Models\User;
use App\Notifications\OrganizationInvitationReceived;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;

test('a user with ManageMembers can invite one or more emails to an existing role', function () {
    Notification::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails'      => ['a@example.com', 'b@example.com'],
            'access_type' => 'role',
            'role'        => DefaultOrganizationRoles::MANAGER,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $invitations = OrganizationInvitation::query()->where('organization_id', $organization->id)->get();

    expect($invitations)->toHaveCount(2);
    expect($invitations->pluck('role')->unique()->all())->toBe([DefaultOrganizationRoles::MANAGER]);

    Notification::assertSentOnDemand(
        OrganizationInvitationReceived::class,
        fn($notification, $channels, $notifiable) => in_array($notifiable->routes['mail'], ['a@example.com', 'b@example.com'], true)
    );
});

test('choosing custom access creates one shared invite-only role for the whole submission', function () {
    Notification::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails'      => ['a@example.com', 'b@example.com'],
            'access_type' => 'custom',
            'permissions' => ['manage members'],
        ])
        ->assertSessionHasNoErrors();

    $invitations = OrganizationInvitation::query()->where('organization_id', $organization->id)->get();

    expect($invitations)->toHaveCount(2);
    expect($invitations->pluck('role')->unique())->toHaveCount(1);

    $roleSlug = $invitations->first()->role;

    $role = $organization->run(fn() => Role::with('rolePermissions')->where('slug', $roleSlug)->first());

    expect($role->is_invite_only)->toBeTrue();
    expect($role->hasPermission(OrganizationPermission::ManageMembers))->toBeTrue();
    expect($role->hasPermission(OrganizationPermission::DeleteOrganization))->toBeFalse();
});

test('inviting an email that is already a member is rejected', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id, 'email' => 'existing@example.com']);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($owner)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails'      => ['existing@example.com'],
            'access_type' => 'role',
            'role'        => DefaultOrganizationRoles::MEMBER,
        ])
        ->assertSessionHasErrors(['emails.0']);

    expect(OrganizationInvitation::query()->count())->toBe(0);
});

test('inviting an email with an existing pending invitation is rejected', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'email'           => 'pending@example.com',
        'expires_at'      => now()->addDay(),
    ]);

    actingAs($owner)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails'      => ['pending@example.com'],
            'access_type' => 'role',
            'role'        => DefaultOrganizationRoles::MEMBER,
        ])
        ->assertSessionHasErrors(['emails.0']);

    expect(OrganizationInvitation::query()->count())->toBe(1);
});

test('a user without ManageMembers cannot invite', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($member)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails'      => ['someone@example.com'],
            'access_type' => 'role',
            'role'        => DefaultOrganizationRoles::MEMBER,
        ])
        ->assertForbidden();
});
