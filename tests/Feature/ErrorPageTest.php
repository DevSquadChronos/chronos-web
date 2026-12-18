<?php

declare(strict_types = 1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\withHeader;
use function Pest\Laravel\withUnencryptedCookie;

beforeEach(function (): void {
    Route::middleware('web')->get('/simulate-server-error', function (): never {
        throw new RuntimeException('Simulated server error.');
    });
});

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

test('the error page is given the language kept in the cookie', function (string $cookie, string $expected): void {
    withUnencryptedCookie('language', $cookie)
        ->get('/does-not-exist')
        ->assertNotFound()
        ->assertInertia(fn(Assert $page) => $page->where('locale', $expected));
})->with([
    'portuguese'  => ['pt', 'pt'],
    'spanish'     => ['es', 'es'],
    'unsupported' => ['fr', 'en'],
]);

test('the error page follows the browser language without the cookie', function (): void {
    withHeader('Accept-Language', 'es-ES,es;q=0.9')
        ->get('/does-not-exist')
        ->assertNotFound()
        ->assertInertia(fn(Assert $page) => $page->where('locale', 'es'));
});

test('the error page is in english without the cookie', function (): void {
    get('/does-not-exist')
        ->assertNotFound()
        ->assertInertia(fn(Assert $page) => $page->where('locale', 'en'));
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

test('server errors render the Chronos error page with a 500 status', function (): void {
    config(['app.debug' => false]);

    get('/simulate-server-error')
        ->assertStatus(500)
        ->assertInertia(fn(Assert $page) => $page
            ->component('errors/error')
            ->where('status', 500));
});

test('server errors on Inertia visits render the Chronos error page with a 500 status', function (): void {
    config(['app.debug' => false]);

    get('/simulate-server-error', [
        'X-Inertia'         => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
    ])
        ->assertStatus(500)
        ->assertHeader('X-Inertia', 'true')
        ->assertJsonPath('component', 'errors/error')
        ->assertJsonPath('props.status', 500);
});

test('server errors keep the debug page when debug mode is enabled', function (): void {
    config(['app.debug' => true]);

    get('/simulate-server-error')
        ->assertStatus(500)
        ->assertSee('Simulated server error.')
        ->assertDontSee('<script data-page="app"', false);
});
