<?php

declare(strict_types = 1);

use App\Actions\Organizations\CreateOrganization;
use App\Models\Organization;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('users without an organization can view the onboarding page', function (): void {
    $user = User::factory()->create();

    actingAs($user)
        ->get(route('onboarding.organization.create'))
        ->assertOk();
});

test('users with an organization are redirected away from onboarding', function (): void {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('onboarding.organization.create'))
        ->assertRedirect(route('dashboard.index', ['organization' => $user->currentOrganization->slug]));
});

test('submitting the onboarding form creates an organization owned by the user', function (): void {
    $user = User::factory()->create();

    actingAs($user)
        ->post(route('onboarding.organization.store'), ['name' => 'Acme Inc'])
        ->assertSessionHasNoErrors();

    $organization = Organization::where('name', 'Acme Inc')->first();

    expect($organization)->not->toBeNull()
        ->and($user->ownedOrganizations()->exists())->toBeTrue();
});

test('submitting the onboarding form seeds the default roles for the new organization', function (): void {
    $user = User::factory()->create();

    actingAs($user)
        ->post(route('onboarding.organization.store'), ['name' => 'Acme Inc'])
        ->assertSessionHasNoErrors();

    $organization = Organization::where('name', 'Acme Inc')->firstOrFail();

    expect($organization->roles()->pluck('slug')->sort()->values()->all())->toBe([
        DefaultOrganizationRoles::ADMIN,
        DefaultOrganizationRoles::MANAGER,
        DefaultOrganizationRoles::MEMBER,
        DefaultOrganizationRoles::OWNER,
    ])->and($user->isOwnerOf($organization))->toBeTrue();
});

test('organization name is required', function (): void {
    $user = User::factory()->create();

    actingAs($user)
        ->post(route('onboarding.organization.store'), ['name' => ''])
        ->assertSessionHasErrors('name');

    expect($user->refresh()->current_organization_id)->toBeNull();
});

test('organizations table has slug and data columns', function (): void {
    expect(Schema::hasColumns('organizations', ['slug', 'data']))->toBeTrue();
});

test('the onboarding form creates no organization while organization creation is turned off', function (): void {
    $user = User::factory()->create();

    PlatformSetting::factory()->organizationCreationDisabled()->create();

    actingAs($user)
        ->post(route('onboarding.organization.store'), ['name' => 'Acme Inc'])
        ->assertSessionHasErrors(['name' => 'Creating organizations is currently unavailable.']);

    expect(Organization::where('name', 'Acme Inc')->exists())->toBeFalse()
        ->and($user->ownedOrganizations()->exists())->toBeFalse();
});

test('users without an organization still reach the onboarding page while organization creation is turned off', function (): void {
    $user = User::factory()->create();

    PlatformSetting::factory()->organizationCreationDisabled()->create();

    actingAs($user)
        ->get(route('onboarding.organization.create'))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('onboarding/organization')
            ->where('can.createOrganization', false));
});

test('onboarding defaults the organization timezone to UTC', function (): void {
    $user = User::factory()->create();

    actingAs($user)
        ->post(route('onboarding.organization.store'), ['name' => 'Acme Inc'])
        ->assertSessionHasNoErrors();

    expect(Organization::where('name', 'Acme Inc')->firstOrFail()->timezone)->toBe('UTC');
});

test('onboarding accepts a valid timezone for the organization', function (): void {
    $user = User::factory()->create();

    actingAs($user)
        ->post(route('onboarding.organization.store'), ['name' => 'Acme Inc', 'timezone' => 'Asia/Tokyo'])
        ->assertSessionHasNoErrors();

    expect(Organization::where('name', 'Acme Inc')->firstOrFail()->timezone)->toBe('Asia/Tokyo');
});

test('onboarding rejects an invalid timezone', function (): void {
    $user = User::factory()->create();

    actingAs($user)
        ->post(route('onboarding.organization.store'), ['name' => 'Acme Inc', 'timezone' => 'Not/AZone'])
        ->assertSessionHasErrors('timezone');

    expect(Organization::where('name', 'Acme Inc')->exists())->toBeFalse();
});

test('a failure while creating the organization is reported and shown on the name field', function (): void {
    $user = User::factory()->create();
    Exceptions::fake();
    $this->mock(CreateOrganization::class)->shouldReceive('handle')->andThrow(new RuntimeException('database down'));

    actingAs($user)
        ->post(route('onboarding.organization.store'), ['name' => 'Acme Inc'])
        ->assertSessionHasErrors(['name' => 'We could not create your organization. Please try again.']);

    Exceptions::assertReported(fn(RuntimeException $exception) => $exception->getMessage() === 'database down');
});
