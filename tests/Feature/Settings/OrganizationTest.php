<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;
use App\Notifications\OrganizationInvitationReceived;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('organization settings page is displayed for the owner', function (): void {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('organization.edit', ['organization' => $user->currentOrganization->slug]))
        ->assertOk();
});

test('the owner can rename the organization', function (): void {
    $user = User::factory()->withOrganization()->create();
    $slug = $user->currentOrganization->slug;

    actingAs($user)
        ->put(route('organization.update', ['organization' => $slug]), ['name' => 'New name'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('organization.edit', ['organization' => $slug]));

    expect($user->currentOrganization->fresh()->name)->toBe('New name');
});

test('a user without ManageOrganization cannot view the organization settings page', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    actingAs($manager)
        ->get(route('organization.edit', ['organization' => $organization->slug]))
        ->assertForbidden();
});

test('a user without ManageOrganization cannot rename the organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    actingAs($manager)
        ->put(route('organization.update', ['organization' => $organization->slug]), ['name' => 'New name'])
        ->assertForbidden();

    expect($organization->fresh()->name)->not->toBe('New name');
});

test('an admin can view and update the organization settings', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    actingAs($admin)
        ->get(route('organization.edit', ['organization' => $organization->slug]))
        ->assertOk();

    actingAs($admin)
        ->put(route('organization.update', ['organization' => $organization->slug]), ['name' => 'Renamed by admin'])
        ->assertRedirect(route('organization.edit', ['organization' => $organization->slug]));

    expect($organization->fresh()->name)->toBe('Renamed by admin');
});

test('the owner can rename the organization to a name at either length boundary', function (int $length): void {
    $user = User::factory()->withOrganization()->create();
    $slug = $user->currentOrganization->slug;
    $name = str_repeat('a', $length);

    actingAs($user)
        ->put(route('organization.update', ['organization' => $slug]), ['name' => $name])
        ->assertSessionHasNoErrors();

    expect($user->currentOrganization->fresh()->name)->toBe($name);
})->with([
    'lower boundary' => 2,
    'upper boundary' => 60,
]);

test('the owner cannot rename the organization to a name outside the length boundaries', function (string $name): void {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $original     = $organization->name;

    actingAs($user)
        ->put(route('organization.update', ['organization' => $organization->slug]), ['name' => $name])
        ->assertSessionHasErrors('name');

    expect($organization->fresh()->name)->toBe($original);
})->with([
    'too short'             => 'a',
    'too long'              => str_repeat('a', 61),
    'too long once trimmed' => '  ' . str_repeat('a', 61) . '  ',
]);

test('the owner can save the organization settings without changing the name', function (): void {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    actingAs($user)
        ->put(route('organization.update', ['organization' => $organization->slug]), ['name' => $organization->name])
        ->assertSessionHasNoErrors();

    expect($organization->fresh()->name)->toBe($organization->name);
});

test('the owner cannot rename the organization to the name of another organization they own', function (): void {
    $user  = User::factory()->withOrganization()->create();
    $other = Organization::factory()->create(['name' => 'Acme Industries']);
    $other->addOwner($user);

    $organization = $user->currentOrganization;
    $original     = $organization->name;

    actingAs($user)
        ->put(route('organization.update', ['organization' => $organization->slug]), ['name' => 'Acme Industries'])
        ->assertSessionHasErrors('name');

    expect($organization->fresh()->name)->toBe($original);
});

test('organization name length is counted in characters rather than bytes', function (): void {
    $user = User::factory()->withOrganization()->create();
    $slug = $user->currentOrganization->slug;
    $name = str_repeat('á', 60);

    actingAs($user)
        ->put(route('organization.update', ['organization' => $slug]), ['name' => $name])
        ->assertSessionHasNoErrors();

    expect($user->currentOrganization->fresh()->name)->toBe($name);
});

test('renaming the organization stores the trimmed name', function (): void {
    $user = User::factory()->withOrganization()->create();
    $slug = $user->currentOrganization->slug;

    actingAs($user)
        ->put(route('organization.update', ['organization' => $slug]), ['name' => '  Acme Industries  '])
        ->assertSessionHasNoErrors();

    expect($user->currentOrganization->fresh()->name)->toBe('Acme Industries');
});

test('the owner cannot rename the organization to a whitespace only name', function (): void {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $original     = $organization->name;

    actingAs($user)
        ->put(route('organization.update', ['organization' => $organization->slug]), ['name' => '   '])
        ->assertSessionHasErrors('name');

    expect($organization->fresh()->name)->toBe($original);
});

test('renaming the organization updates the name shared with every page', function (): void {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    actingAs($user)
        ->put(route('organization.update', ['organization' => $organization->slug]), ['name' => 'Acme Industries'])
        ->assertSessionHasNoErrors();

    actingAs($user)
        ->get(route('organization.edit', ['organization' => $organization->slug]))
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('organization.name', 'Acme Industries')
                ->where('organizations.0.name', 'Acme Industries')
        );
});

test('an invitation sent after a rename carries the new organization name', function (): void {
    Notification::fake();

    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    actingAs($user)
        ->put(route('organization.update', ['organization' => $organization->slug]), ['name' => 'Acme Industries'])
        ->assertSessionHasNoErrors();

    actingAs($user)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails' => ['new-hire@example.com'],
            'role'   => DefaultOrganizationRoles::MANAGER,
        ])
        ->assertSessionHasNoErrors();

    Notification::assertSentOnDemand(
        OrganizationInvitationReceived::class,
        fn(OrganizationInvitationReceived $notification, array $channels, object $notifiable) => $notification->toMail($notifiable)->subject === "You've been invited to join Acme Industries"
    );
});

test('the general tab is the organization settings landing page', function (): void {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('organization.edit', ['organization' => $user->currentOrganization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('organization-settings/general'));
});

test('the danger zone tab is a separate page reachable by an owner', function (): void {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    actingAs($user)
        ->get(route('organization.dangerZone', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->component('organization-settings/danger-zone')
                ->where('organization.name', $organization->name)
        );
});

test('the danger zone tab is refused to a member who cannot delete the organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($member)
        ->get(route('organization.dangerZone', ['organization' => $organization->slug]))
        ->assertForbidden();
});
