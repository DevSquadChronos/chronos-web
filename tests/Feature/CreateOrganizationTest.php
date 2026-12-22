<?php

declare(strict_types = 1);

use App\Actions\Organizations\CreateOrganization;
use App\Actions\Organizations\UpdateOrganizationCreationAvailability;
use App\Models\Organization;
use App\Models\PlatformSetting;
use App\Models\User;
use Illuminate\Support\Facades\Exceptions;

use function Pest\Laravel\actingAs;

test('a user can create an additional organization and it becomes their current one', function (): void {
    $user                   = User::factory()->withOrganization()->create();
    $previousOrganizationId = $user->current_organization_id;

    actingAs($user)
        ->post(route('organizations.store'), ['name' => 'Acme Inc'])
        ->assertSessionHasNoErrors();

    $organization = Organization::where('name', 'Acme Inc')->first();

    expect($organization)->not->toBeNull()
        ->and($user->ownedOrganizations()->count())->toBe(2);

    actingAs($user)->get(route('dashboard.index', ['organization' => $organization->slug]));

    expect($user->refresh()->current_organization_id)
        ->toBe($organization->id)
        ->not->toBe($previousOrganizationId);
});

test('a user cannot own two organizations with the same name', function (): void {
    $user         = User::factory()->create();
    $organization = Organization::factory()->create(['name' => 'Teste']);
    $organization->addOwner($user);

    actingAs($user)
        ->post(route('organizations.store'), ['name' => 'Teste'])
        ->assertSessionHasErrors('name');
});

test('organization name is required', function (): void {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->post(route('organizations.store'), ['name' => ''])
        ->assertSessionHasErrors('name');
});

test('an organization cannot be created with a name outside the length boundaries', function (string $name): void {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->post(route('organizations.store'), ['name' => $name])
        ->assertSessionHasErrors('name');

    expect(Organization::where('name', $name)->exists())->toBeFalse();
})->with([
    'too short' => 'a',
    'too long'  => str_repeat('a', 61),
]);

test('an organization can be created with a name at either length boundary', function (int $length): void {
    $user = User::factory()->create();
    $name = str_repeat('a', $length);

    actingAs($user)
        ->post(route('onboarding.organization.store'), ['name' => $name])
        ->assertSessionHasNoErrors();

    expect(Organization::where('name', $name)->exists())->toBeTrue();
})->with([
    'lower boundary' => 2,
    'upper boundary' => 60,
]);

test('a user cannot create an additional organization while organization creation is turned off', function (): void {
    $user                   = User::factory()->withOrganization()->create();
    $previousOrganizationId = $user->current_organization_id;

    PlatformSetting::factory()->organizationCreationDisabled()->create();

    actingAs($user)
        ->post(route('organizations.store'), ['name' => 'Acme Inc'])
        ->assertSessionHasErrors(['name' => 'Creating organizations is currently unavailable.']);

    expect(Organization::where('name', 'Acme Inc')->exists())->toBeFalse()
        ->and($user->ownedOrganizations()->count())->toBe(1)
        ->and($user->refresh()->current_organization_id)->toBe($previousOrganizationId);
});

test('a user can create an organization again once organization creation is turned back on', function (): void {
    $user = User::factory()->withOrganization()->create();

    PlatformSetting::factory()->organizationCreationDisabled()->create();
    app(UpdateOrganizationCreationAvailability::class)->handle(true);

    actingAs($user)
        ->post(route('organizations.store'), ['name' => 'Acme Inc'])
        ->assertSessionHasNoErrors();

    expect(Organization::where('name', 'Acme Inc')->exists())->toBeTrue()
        ->and($user->ownedOrganizations()->count())->toBe(2);
});

test('an organization created without a timezone defaults to UTC', function (): void {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->post(route('organizations.store'), ['name' => 'Acme Inc'])
        ->assertSessionHasNoErrors();

    expect(Organization::where('name', 'Acme Inc')->firstOrFail()->timezone)->toBe('UTC');
});

test('an organization can be created with a valid timezone', function (): void {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->post(route('organizations.store'), ['name' => 'Acme Inc', 'timezone' => 'Asia/Tokyo'])
        ->assertSessionHasNoErrors();

    expect(Organization::where('name', 'Acme Inc')->firstOrFail()->timezone)->toBe('Asia/Tokyo');
});

test('an organization cannot be created with an invalid timezone', function (): void {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->post(route('organizations.store'), ['name' => 'Acme Inc', 'timezone' => 'Not/AZone'])
        ->assertSessionHasErrors('timezone');

    expect(Organization::where('name', 'Acme Inc')->exists())->toBeFalse();
});

test('a failure while creating the organization is reported and shown on the name field', function (): void {
    $user = User::factory()->create();
    Exceptions::fake();
    $this->mock(CreateOrganization::class)->shouldReceive('handle')->andThrow(new RuntimeException('database down'));

    actingAs($user)
        ->post(route('organizations.store'), ['name' => 'Acme Inc'])
        ->assertSessionHasErrors(['name' => 'We could not create your organization. Please try again.']);

    Exceptions::assertReported(fn(RuntimeException $exception) => $exception->getMessage() === 'database down');
});
