<?php

declare(strict_types = 1);

use App\Enums\Language;
use App\Models\User;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

test('a member sees the portal in their saved language', function (Language $language): void {
    $user = User::factory()->speaking($language)->create();

    actingAs($user)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('<html lang="' . $language->value . '"', false);

    expect(app()->getLocale())->toBe($language->value);
})->with([
    'portuguese' => [Language::Pt],
    'spanish'    => [Language::Es],
    'english'    => [Language::En],
]);

test('a guest sees the portal in english', function (): void {
    get(route('login'))
        ->assertOk()
        ->assertSee('<html lang="en"', false);

    expect(app()->getLocale())->toBe('en');
});

test('an unsupported stored language falls back to english', function (): void {
    $user = User::factory()->create();

    DB::table('users')->where('id', $user->id)->update(['language' => 'fr']);

    actingAs($user->fresh())
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('<html lang="en"', false);

    expect(app()->getLocale())->toBe('en');
});

test('the language is remembered in a plain cookie', function (Language $language): void {
    $user = User::factory()->speaking($language)->create();

    actingAs($user)
        ->get(route('profile.edit'))
        ->assertCookie('language', $language->value, false);
})->with([
    'portuguese' => [Language::Pt],
    'spanish'    => [Language::Es],
]);

test('a guest who has not picked a language gets no language cookie', function (): void {
    get(route('login'))->assertCookieMissing('language');
});

test('the cookie is not sent again while it already matches', function (): void {
    $user = User::factory()->speaking(Language::Pt)->create();

    actingAs($user)
        ->withUnencryptedCookie('language', 'pt')
        ->get(route('profile.edit'))
        ->assertCookieMissing('language');
});

test('changing the language refreshes the cookie', function (): void {
    $user = User::factory()->speaking(Language::Pt)->create();

    actingAs($user)
        ->withUnencryptedCookie('language', 'pt')
        ->patch(route('language.update'), ['language' => 'es'])
        ->assertCookie('language', 'es', false);
});
