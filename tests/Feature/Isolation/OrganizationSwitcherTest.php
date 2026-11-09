<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

test('the switcher shows the member role name of every organization, on tenant and central pages', function (string $page): void {
    $member = User::factory()->create();

    $alpha = User::factory()->withOrganization('Alpha')->create()->currentOrganization;
    $beta  = User::factory()->withOrganization('Beta')->create()->currentOrganization;
    $gamma = User::factory()->withOrganization('Gamma')->create()->currentOrganization;

    $customRole = $gamma->run(fn() => Role::factory()->create(['name' => 'Gamma Reviewer']));

    $alpha->users()->attach($member, ['role_id' => $alpha->roleIdFor(DefaultOrganizationRoles::ADMIN)]);
    $beta->users()->attach($member, ['role_id' => $beta->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $gamma->users()->attach($member, ['role_id' => $customRole->id]);

    $member->update(['current_organization_id' => $alpha->id]);

    $url = $page === 'tenant'
        ? route('dashboard.admin', ['organization' => $alpha->slug])
        : route('profile.edit');

    actingAs($member)
        ->get($url)
        ->assertOk()
        ->assertInertia(fn($inertia) => $inertia
            ->where('organizations.0.name', 'Alpha')
            ->where('organizations.0.role', DefaultOrganizationRoles::definitions()[DefaultOrganizationRoles::ADMIN]['name'])
            ->where('organizations.1.name', 'Beta')
            ->where('organizations.1.role', DefaultOrganizationRoles::definitions()[DefaultOrganizationRoles::MEMBER]['name'])
            ->where('organizations.2.name', 'Gamma')
            ->where('organizations.2.role', 'Gamma Reviewer'));
})->with(['tenant', 'central']);

test('permissions of a role in another organization never leak into the current one', function (): void {
    $member = User::factory()->create();

    $alpha = User::factory()->withOrganization()->create()->currentOrganization;
    $beta  = User::factory()->withOrganization()->create()->currentOrganization;

    $alpha->users()->attach($member, ['role_id' => $alpha->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $beta->users()->attach($member, ['role_id' => $beta->roleIdFor(DefaultOrganizationRoles::OWNER)]);

    $beta->run(fn() => expect($member->hasOrganizationPermission($alpha, OrganizationPermission::ManageRoles))->toBeFalse());

    $alpha->run(fn() => expect($member->hasOrganizationPermission($beta, OrganizationPermission::ManageRoles))->toBeTrue());
});
