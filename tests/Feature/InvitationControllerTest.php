<?php

declare(strict_types = 1);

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
            'emails' => ['a@example.com', 'b@example.com'],
            'role'   => DefaultOrganizationRoles::MANAGER,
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

test('choosing custom permissions does not create a reusable role', function () {
    Notification::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $roleCountBefore = $organization->run(fn() => Role::query()->count());

    actingAs($owner)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails'      => ['a@example.com', 'b@example.com'],
            'role'        => 'custom',
            'permissions' => ['manage members'],
        ])
        ->assertSessionHasNoErrors();

    $invitations = OrganizationInvitation::query()->where('organization_id', $organization->id)->get();

    expect($invitations)->toHaveCount(2);
    expect($invitations->pluck('role')->unique()->all())->toBe([DefaultOrganizationRoles::CUSTOM]);
    expect($invitations->pluck('custom_permissions')->all())->toBe([
        ['manage members'],
        ['manage members'],
    ]);

    $roleCountAfter = $organization->run(fn() => Role::query()->count());

    expect($roleCountAfter)->toBe($roleCountBefore);
});

test('an invitation can carry the view team screencasts custom permission', function () {
    Notification::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails'      => ['a@example.com'],
            'role'        => 'custom',
            'permissions' => ['view team screencasts'],
        ])
        ->assertSessionHasNoErrors();

    $invitation = OrganizationInvitation::query()->where('organization_id', $organization->id)->firstOrFail();

    expect($invitation->custom_permissions)->toBe(['view team screencasts']);
});

test('the internal Custom Role slug cannot be selected directly as an invite role', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails' => ['a@example.com'],
            'role'   => DefaultOrganizationRoles::CUSTOM,
        ])
        ->assertSessionHasErrors(['role']);

    expect(OrganizationInvitation::query()->count())->toBe(0);
});

test('a user with ManageMembers but without ManageRoles cannot invite with custom permissions', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    actingAs($manager)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails'      => ['accomplice@example.com'],
            'role'        => 'custom',
            'permissions' => ['manage roles'],
        ])
        ->assertForbidden();

    expect(OrganizationInvitation::query()->count())->toBe(0);
});

test('custom permissions can be left empty', function () {
    Notification::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails' => ['a@example.com'],
            'role'   => 'custom',
        ])
        ->assertSessionHasNoErrors();

    $invitation = OrganizationInvitation::query()->where('organization_id', $organization->id)->first();

    expect($invitation->role)->toBe(DefaultOrganizationRoles::CUSTOM);
    expect($invitation->custom_permissions)->toBe([]);
});

test('inviting an email that is already a member is rejected', function () {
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
            'emails' => ['pending@example.com'],
            'role'   => DefaultOrganizationRoles::MEMBER,
        ])
        ->assertSessionHasErrors(['emails.0']);

    expect(OrganizationInvitation::query()->count())->toBe(1);
});

test('inviting someone as Owner is rejected', function () {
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

test('a user without ManageMembers cannot invite', function () {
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
