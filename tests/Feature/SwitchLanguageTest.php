<?php

declare(strict_types = 1);

use App\Enums\Language;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\from;
use function Pest\Laravel\withHeader;

beforeEach(function (): void {
    config()->set('landing.enabled', true);
});

test('a guest who picked a language sees public pages in it', function (Language $language): void {
    $this->withUnencryptedCookie('language', $language->value)
        ->get(route('welcome'))
        ->assertSee('<html lang="' . $language->value . '"', false)
        ->assertInertia(fn(Assert $page) => $page->where('locale', $language->value));
})->with([
    'portuguese' => [Language::Pt],
    'spanish'    => [Language::Es],
]);

test('a guest without a choice gets their browser language when supported', function (): void {
    withHeader('Accept-Language', 'es-ES,es;q=0.9,en;q=0.8')
        ->get(route('welcome'))
        ->assertInertia(fn(Assert $page) => $page->where('locale', 'es'))
        ->assertCookieMissing('language');
});

test('a guest whose browser asks only for a regional variant gets the base language', function (): void {
    withHeader('Accept-Language', 'pt-PT')
        ->get(route('welcome'))
        ->assertInertia(fn(Assert $page) => $page->where('locale', 'pt'));
});

test('an unknown language cookie falls back to the browser language', function (): void {
    $this->withUnencryptedCookie('language', 'xx')
        ->withHeader('Accept-Language', 'es')
        ->get(route('welcome'))
        ->assertInertia(fn(Assert $page) => $page->where('locale', 'es'));
});

test('a guest with an unsupported browser language gets english', function (): void {
    withHeader('Accept-Language', 'fr-FR,fr;q=0.9')
        ->get(route('welcome'))
        ->assertInertia(fn(Assert $page) => $page->where('locale', 'en'));
});

test('the chosen language wins over the browser language', function (): void {
    $this->withUnencryptedCookie('language', 'pt')
        ->withHeader('Accept-Language', 'es-ES')
        ->get(route('welcome'))
        ->assertInertia(fn(Assert $page) => $page->where('locale', 'pt'));
});

test('a guest can switch the language', function (): void {
    from(route('welcome'))
        ->put(route('language.change'), ['language' => 'es'])
        ->assertRedirect(route('welcome'))
        ->assertCookie('language', 'es', false);
});

test('an unknown language is rejected', function (): void {
    from(route('welcome'))
        ->put(route('language.change'), ['language' => 'fr'])
        ->assertSessionHasErrors('language');
});

test('switching the language is throttled', function (): void {
    foreach (range(1, 10) as $attempt) {
        from(route('welcome'))->put(route('language.change'), ['language' => 'es'])->assertRedirect();
    }

    from(route('welcome'))->put(route('language.change'), ['language' => 'es'])->assertTooManyRequests();
});

test('a member keeps their saved language over the cookie and browser', function (): void {
    $user = User::factory()->speaking(Language::Pt)->create();

    actingAs($user)
        ->withUnencryptedCookie('language', 'es')
        ->withHeader('Accept-Language', 'es-ES')
        ->get(route('welcome'))
        ->assertInertia(fn(Assert $page) => $page->where('locale', 'pt'));
});

test('a member who switches the language keeps it on their profile', function (): void {
    $user = User::factory()->speaking(Language::En)->create();

    actingAs($user)
        ->from(route('welcome'))
        ->put(route('language.change'), ['language' => 'pt'])
        ->assertRedirect(route('welcome'))
        ->assertCookie('language', 'pt', false);

    expect($user->fresh()->language)->toBe(Language::Pt);
});
