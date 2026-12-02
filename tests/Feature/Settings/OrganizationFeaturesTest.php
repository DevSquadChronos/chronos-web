<?php

declare(strict_types = 1);

use App\Features\ProductManagerReportingLine;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

test('the owner sees the features page with the flag off by default', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->get(route('features.edit', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('organization-settings/features')
            ->where('features.productManagerReportingLine', false));
});

test('the features page reflects an active flag', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    Feature::for($organization)->activate(ProductManagerReportingLine::class);

    actingAs($owner)
        ->get(route('features.edit', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('features.productManagerReportingLine', true));
});

test('an admin can enable the product manager reporting line', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs(activeMemberOf($organization, DefaultOrganizationRoles::ADMIN))
        ->put(route('features.update', ['organization' => $organization->slug]), [
            'product_manager_reporting_line' => true,
        ])
        ->assertRedirect(route('features.edit', ['organization' => $organization->slug]));

    expect(Feature::for($organization)->active(ProductManagerReportingLine::class))->toBeTrue();
});

test('an owner can disable the product manager reporting line', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    Feature::for($organization)->activate(ProductManagerReportingLine::class);

    actingAs($owner)
        ->put(route('features.update', ['organization' => $organization->slug]), [
            'product_manager_reporting_line' => false,
        ])
        ->assertRedirect(route('features.edit', ['organization' => $organization->slug]));

    expect(Feature::for($organization)->active(ProductManagerReportingLine::class))->toBeFalse();
});

test('the update requires a boolean value', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->put(route('features.update', ['organization' => $organization->slug]), [])
        ->assertSessionHasErrors(['product_manager_reporting_line']);
});

test('members and product managers cannot view or change features', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    foreach ([DefaultOrganizationRoles::MANAGER, DefaultOrganizationRoles::MEMBER] as $slug) {
        actingAs(activeMemberOf($organization, $slug))
            ->get(route('features.edit', ['organization' => $organization->slug]))
            ->assertForbidden();

        actingAs(activeMemberOf($organization, $slug))
            ->put(route('features.update', ['organization' => $organization->slug]), [
                'product_manager_reporting_line' => true,
            ])
            ->assertForbidden();
    }

    expect(Feature::for($organization)->active(ProductManagerReportingLine::class))->toBeFalse();
});

test('guests are redirected to login', function (): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;

    get(route('features.edit', ['organization' => $organization->slug]))
        ->assertRedirect(route('login'));
});
