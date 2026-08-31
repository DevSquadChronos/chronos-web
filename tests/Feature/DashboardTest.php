<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Vite;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

test('guests are redirected to the login page', function () {
    $organization = Organization::factory()->create();

    get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertRedirect(route('login'));
});

test('unverified users are redirected to verification notice', function () {
    $organization = Organization::factory()->create();
    $user         = User::factory()->unverified()->create();
    $organization->addOwner($user);

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertRedirect(route('verification.notice'));
});

test('an unknown organization slug is a 404, not a 500', function () {
    get('/not-a-real-slug/dashboard')
        ->assertNotFound();
});

test('users without an organization are redirected to onboarding', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->get(route('home'))
        ->assertRedirect(route('onboarding.organization.create'));
});

test('a user removed from their current organization is redirected to onboarding, not a 404', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $organization->users()->detach($user);

    actingAs($user)
        ->get(route('home'))
        ->assertRedirect(route('onboarding.organization.create'));
});

test('authenticated users can visit their organization dashboard', function () {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $user->currentOrganization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('dashboard'));
});

test('the dashboard defaults the range prop to 7 when no query param is given', function () {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $user->currentOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('range', 7));
});

test('the dashboard range prop accepts valid query param values', function (int $range) {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $user->currentOrganization->slug,
            'range'        => $range,
        ]))
        ->assertInertia(fn(Assert $page) => $page->where('range', $range));
})->with([7, 14, 30]);

test('the dashboard range prop falls back to 7 for invalid query param values', function (mixed $range) {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', [
            'organization' => $user->currentOrganization->slug,
            'range'        => $range,
        ]))
        ->assertInertia(fn(Assert $page) => $page->where('range', 7));
})->with([99, 0, -7, 'abc']);

test('the dashboard does not rewrite asset urls to the tenant asset route', function () {
    // Force built-asset mode: with the Vite dev server's `public/hot` file
    // present (e.g. during local `pnpm dev`), asset() never resolves to a
    // /build/ path either way, which would make this assertion pass for the
    // wrong reason and let a regression back in unnoticed.
    app(Vite::class)->useHotFile(storage_path('framework/testing/definitely-not-hot'));

    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $user->currentOrganization->slug]))
        ->assertOk()
        ->assertSee('/build/', false)
        ->assertDontSee('/tenancy/assets/', false);
});
