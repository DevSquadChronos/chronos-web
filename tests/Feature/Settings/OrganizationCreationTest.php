<?php

declare(strict_types = 1);

use App\Enums\Can;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    seedPermissions();
});

function platformManager(): User
{
    return User::factory()->withOrganization('DevSquad')->can(Can::ManageOrganizationCreation)->create();
}

function organizationCreationIsAllowed(): bool
{
    return PlatformSetting::current()->allow_organization_creation;
}

test('a user with the manage organization creation permission can turn organization creation off and on', function (): void {
    $manager      = platformManager();
    $organization = $manager->currentOrganization;
    $route        = route('organization.organizationCreation.update', ['organization' => $organization->slug]);

    actingAs($manager)
        ->put($route, ['allow_organization_creation' => false])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('organization.edit', ['organization' => $organization->slug]))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'Organization creation updated.');

    expect(organizationCreationIsAllowed())->toBeFalse();

    actingAs($manager)
        ->put($route, ['allow_organization_creation' => true])
        ->assertSessionHasNoErrors();

    expect(organizationCreationIsAllowed())->toBeTrue()
        ->and(PlatformSetting::query()->count())->toBe(1);
});

test('organization roles alone do not allow changing organization creation', function (string $role): void {
    $organization = User::factory()->withOrganization('DevSquad')->create()->currentOrganization;
    $member       = activeMemberOf($organization, $role);

    actingAs($member)
        ->put(route('organization.organizationCreation.update', ['organization' => $organization->slug]), ['allow_organization_creation' => false])
        ->assertForbidden();

    actingAs($member)
        ->get(route('organization.edit', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('canManageOrganizationCreation', false));

    expect(organizationCreationIsAllowed())->toBeTrue();
})->with([
    'owner'           => DefaultOrganizationRoles::OWNER,
    'workspace admin' => DefaultOrganizationRoles::ADMIN,
]);

test('organization creation must be turned on or off with a boolean', function (mixed $value): void {
    $manager = platformManager();

    actingAs($manager)
        ->put(route('organization.organizationCreation.update', ['organization' => $manager->currentOrganization->slug]), ['allow_organization_creation' => $value])
        ->assertSessionHasErrors('allow_organization_creation');

    expect(organizationCreationIsAllowed())->toBeTrue();
})->with([
    'missing'     => [null],
    'not boolean' => ['sometimes'],
]);

test('the settings page shows the organization creation switch to users with the permission', function (): void {
    $manager = platformManager();
    $route   = route('organization.edit', ['organization' => $manager->currentOrganization->slug]);

    actingAs($manager)
        ->get($route)
        ->assertInertia(fn(Assert $page) => $page
            ->where('canManageOrganizationCreation', true)
            ->where('can.createOrganization', true));

    PlatformSetting::factory()->organizationCreationDisabled()->create();

    actingAs($manager)
        ->get($route)
        ->assertInertia(fn(Assert $page) => $page
            ->where('canManageOrganizationCreation', true)
            ->where('can.createOrganization', false));
});

test('saving the same choice again changes nothing', function (): void {
    $manager = platformManager();
    $allowed = organizationCreationIsAllowed();

    actingAs($manager)
        ->put(route('organization.organizationCreation.update', ['organization' => $manager->currentOrganization->slug]), ['allow_organization_creation' => $allowed])
        ->assertSessionHasNoErrors();

    expect(organizationCreationIsAllowed())->toBe($allowed);
});
