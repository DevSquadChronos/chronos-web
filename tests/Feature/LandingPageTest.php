<?php

declare(strict_types = 1);

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function (): void {
    config()->set('landing.enabled', true);
});

test('the landing page is not served unless it is enabled', function (): void {
    config()->set('landing.enabled', false);

    get(route('welcome'))->assertNotFound();
});

test('a guest sees the landing page', function (): void {
    get(route('welcome'))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('welcome')
            ->where('meta.title', 'Every hour, accounted for')
            ->where('meta.url', route('welcome')));
});

test('a signed-in member can open the landing page too', function (): void {
    actingAs(User::factory()->create())
        ->get(route('welcome'))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('welcome'));
});

test('the repository and download links come from config', function (): void {
    config()->set('landing.repository_url', 'https://github.com/example/chronos');
    config()->set('services.chronos_app.download_url', 'https://example.com/chronos.dmg');

    get(route('welcome'))->assertInertia(fn(Assert $page) => $page
        ->where('repositoryUrl', 'https://github.com/example/chronos')
        ->where('desktopDownloadUrl', 'https://example.com/chronos.dmg'));
});

test('the repository and download links are null when not configured', function (): void {
    config()->set('landing.repository_url', '');
    config()->set('services.chronos_app.download_url', '');

    get(route('welcome'))->assertInertia(fn(Assert $page) => $page
        ->where('repositoryUrl', null)
        ->where('desktopDownloadUrl', null));
});

test('the page description calls Chronos source-available, not open source', function (): void {
    get(route('welcome'))->assertInertia(fn(Assert $page) => $page
        ->where('meta.description', fn(string $description): bool => str_contains($description, 'source-available')
            && str_contains($description, 'Apache License 2.0 with the Commons Clause')
            && !str_contains(strtolower($description), 'open source')));
});

test('the page meta follows the guest language', function (): void {
    $this->withUnencryptedCookie('language', 'pt')
        ->get(route('welcome'))
        ->assertInertia(fn(Assert $page) => $page
            ->where('locale', 'pt')
            ->where('meta.title', __('Every hour, accounted for', locale: 'pt')));
});

test('the home route still requires sign in', function (): void {
    get('/')->assertRedirect(route('login'));
});
