<?php

declare(strict_types = 1);

use App\Features\ProductManagerReportingLine;
use App\Models\OrganizationUser;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Laravel\Pennant\Feature;

use function Pest\Laravel\actingAs;

test('a reporting line cannot target a product manager from another organization', function (): void {
    $owner         = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create();
    $organizationA = $owner->currentOrganization;
    $organizationB = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create()->currentOrganization;

    Feature::for($organizationA)->activate(ProductManagerReportingLine::class);

    $junior = User::factory()->create(['current_organization_id' => $organizationA->id]);
    $organizationA->users()->attach($junior, ['role_id' => $organizationA->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $outsider = User::factory()->create(['current_organization_id' => $organizationB->id]);
    $organizationB->users()->attach($outsider, ['role_id' => $organizationB->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    actingAs($owner)
        ->patch(route('members.reports-to.update', ['organization' => $organizationA->slug, 'user' => $junior->id]), [
            'reports_to' => $outsider->id,
        ])
        ->assertSessionHasErrors(['reports_to']);

    $membership = OrganizationUser::query()
        ->where('organization_id', $organizationA->id)
        ->where('user_id', $junior->id)
        ->first();

    expect($membership->reports_to_user_id)->toBeNull();
});

test('a reporting line cannot be set for a member of another organization', function (): void {
    $owner         = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create();
    $organizationA = $owner->currentOrganization;
    $organizationB = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create()->currentOrganization;

    Feature::for($organizationA)->activate(ProductManagerReportingLine::class);

    $outsider = User::factory()->create(['current_organization_id' => $organizationB->id]);
    $organizationB->users()->attach($outsider, ['role_id' => $organizationB->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    actingAs($owner)
        ->patch(route('members.reports-to.update', ['organization' => $organizationA->slug, 'user' => $outsider->id]), [
            'reports_to' => null,
        ])
        ->assertNotFound();
});
