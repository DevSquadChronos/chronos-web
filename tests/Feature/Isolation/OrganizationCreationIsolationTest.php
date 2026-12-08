<?php

declare(strict_types = 1);

use App\Enums\Can;
use App\Models\PlatformSetting;
use App\Models\User;

use function Pest\Laravel\actingAs;

test('a user with the manage organization creation permission cannot reach the switch through an organization they do not belong to', function (): void {
    seedPermissions();

    $manager  = User::factory()->withOrganization('DevSquad')->can(Can::ManageOrganizationCreation)->create();
    $customer = User::factory()->withOrganization('Acme')->create()->currentOrganization;

    actingAs($manager)
        ->put(route('organization.organizationCreation.update', ['organization' => $customer->slug]), ['allow_organization_creation' => false])
        ->assertNotFound();

    expect(PlatformSetting::current()->allow_organization_creation)->toBeTrue();
});
