<?php

declare(strict_types = 1);

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

test('unknown browser urls render the Chronos error page with a 404 status', function (): void {
    get('/does-not-exist')
        ->assertNotFound()
        ->assertInertia(fn(Assert $page) => $page
            ->component('errors/error')
            ->where('status', 404));
});

test('unknown organization slugs render the Chronos error page for authenticated users', function (): void {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get('/no-such-organization/dashboard')
        ->assertNotFound()
        ->assertInertia(fn(Assert $page) => $page
            ->component('errors/error')
            ->where('status', 404));
});

test('api urls keep their default error response', function (): void {
    getJson('/api/does-not-exist')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/json');

    get('/api/does-not-exist', ['Accept' => 'text/html'])
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/json');
});

test('json requests outside the api are not given the error page', function (): void {
    getJson('/does-not-exist')
        ->assertNotFound()
        ->assertDontSee('errors/error', false);
});

test('tooling urls are not given the error page', function (string $path): void {
    get($path)->assertDontSee('errors/error', false);
})->with(['/telescope/missing', '/horizon/missing', '/broadcasting/missing']);
