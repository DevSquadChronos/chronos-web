<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

use function Pest\Laravel\actingAs;

test('users without an organization can view the onboarding page', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->get(route('onboarding.organization.create'))
        ->assertOk();
});

test('users with an organization are redirected away from onboarding', function () {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('onboarding.organization.create'))
        ->assertRedirect(route('dashboard.index', ['organization' => $user->currentOrganization->slug]));
});

test('submitting the onboarding form creates an organization owned by the user', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->post(route('onboarding.organization.store'), ['name' => 'Acme Inc'])
        ->assertSessionHasNoErrors();

    $organization = Organization::where('name', 'Acme Inc')->first();

    expect($organization)->not->toBeNull()
        ->and($user->organizations()->wherePivot('role', DefaultOrganizationRoles::OWNER)->exists())->toBeTrue();
});

test('submitting the onboarding form provisions a real tenant database', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->post(route('onboarding.organization.store'), ['name' => 'Acme Inc'])
        ->assertSessionHasNoErrors();

    // Query the organization directly rather than via $user->currentOrganization:
    // current_organization_id is now set only by EnsureOrganizationMembership
    // (Task 6), which runs on the *next* request (the redirect this response
    // carries), not on this POST itself.
    $organization = Organization::where('name', 'Acme Inc')->first();

    expect($organization)->not->toBeNull();

    // stancl/tenancy reverts the 'tenant' connection to unconfigured once the
    // synchronous MigrateDatabase job's `tenants:migrate` command ends tenancy,
    // so DB::connection('tenant') can no longer be resolved directly here.
    // Organization::run() re-initializes tenancy for this specific organization
    // (and safely reverts afterwards), which is the supported way to inspect a
    // tenant's database outside of a tenant-scoped request.
    $hasMigrationsTable = $organization->run(
        fn() => DB::connection('tenant')->getSchemaBuilder()->hasTable('migrations')
    );

    expect($hasMigrationsTable)->toBeTrue();
});

test('organization name is required', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->post(route('onboarding.organization.store'), ['name' => ''])
        ->assertSessionHasErrors('name');

    expect($user->refresh()->current_organization_id)->toBeNull();
});

test('organizations table has slug and data columns', function () {
    expect(Schema::hasColumns('organizations', ['slug', 'data']))->toBeTrue();
});
