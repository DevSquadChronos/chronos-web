<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

test('an owner can delete their organization', function () {
    $owner          = User::factory()->withOrganization()->create();
    $organization   = $owner->currentOrganization;
    $organizationId = $organization->id;

    actingAs($owner)
        ->delete(route('organization.destroy', ['organization' => $organization->slug]), [
            'name' => $organization->name,
        ])
        ->assertRedirect(route('onboarding.organization.create'));

    expect(Organization::find($organizationId))->toBeNull();
    expect(DB::connection(config('tenancy.database.central_connection'))->table('organization_user')->where('organization_id', $organizationId)->exists())->toBeFalse();
});

test('a workspace admin cannot delete the organization', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role' => DefaultOrganizationRoles::ADMIN]);

    actingAs($admin)
        ->delete(route('organization.destroy', ['organization' => $organization->slug]), [
            'name' => $organization->name,
        ])
        ->assertForbidden();

    expect(Organization::find($organization->id))->not->toBeNull();
});

test('deleting with the wrong confirmation name fails validation', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->delete(route('organization.destroy', ['organization' => $organization->slug]), [
            'name' => 'not the right name',
        ])
        ->assertSessionHasErrors('name');

    expect(Organization::find($organization->id))->not->toBeNull();
});
