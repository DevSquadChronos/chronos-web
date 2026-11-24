<?php

declare(strict_types = 1);

use App\Enums\Language;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;

test('the language page renders for a signed-in member', function (): void {
    actingAs(User::factory()->create())
        ->get(route('language.edit'))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('settings/language')->has('availableLocales', 3));
});

test('a member saves their language and the toast speaks it', function (string $value, Language $language, string $toast): void {
    $user = User::factory()->speaking(Language::En)->create();

    actingAs($user)
        ->patch(route('language.update'), ['language' => $value])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('language.edit'))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', $toast);

    expect($user->fresh()->language)->toBe($language);
})->with([
    'portuguese' => ['pt', Language::Pt, 'Idioma atualizado.'],
    'spanish'    => ['es', Language::Es, 'Idioma actualizado.'],
    'english'    => ['en', Language::En, 'Language updated.'],
]);

test('the next page after saving is shown in the new language', function (): void {
    $user = User::factory()->create();

    actingAs($user)->patch(route('language.update'), ['language' => 'pt']);

    actingAs($user->fresh())
        ->get(route('language.edit'))
        ->assertInertia(fn(Assert $page) => $page->where('locale', 'pt'));
});

test('rejects an unsupported or missing language and keeps the stored one', function (mixed $value): void {
    $user = User::factory()->speaking(Language::Pt)->create();

    actingAs($user)
        ->patch(route('language.update'), ['language' => $value])
        ->assertSessionHasErrors('language');

    expect($user->fresh()->language)->toBe(Language::Pt);
})->with([
    'unsupported' => ['fr'],
    'empty'       => [''],
    'null'        => [null],
    'array'       => [['pt']],
]);

test('a guest cannot change a language', function (): void {
    $user = User::factory()->speaking(Language::En)->create();

    patch(route('language.update'), ['language' => 'pt'])->assertRedirect(route('login'));

    expect($user->fresh()->language)->toBe(Language::En);
});

test('a member only changes their own language', function (): void {
    $member = User::factory()->speaking(Language::En)->create();
    $other  = User::factory()->speaking(Language::Es)->create();

    actingAs($member)
        ->patch(route('language.update'), ['language' => 'pt', 'user_id' => $other->id, 'id' => $other->id])
        ->assertSessionHasNoErrors();

    expect($member->fresh()->language)->toBe(Language::Pt)
        ->and($other->fresh()->language)->toBe(Language::Es);
});

test('changing the language is throttled', function (): void {
    $user = User::factory()->create();

    foreach (range(1, 10) as $attempt) {
        actingAs($user)->patch(route('language.update'), ['language' => 'pt'])->assertRedirect();
    }

    actingAs($user)->patch(route('language.update'), ['language' => 'pt'])->assertTooManyRequests();
});

test('a language set by the desktop app is the one the portal shows next', function (): void {
    $user = User::factory()->speaking(Language::En)->create();

    $this->withHeaders(tokenHeaderFor($user))
        ->putJson('/api/auth/language', ['language' => 'es'])
        ->assertOk();

    app('auth')->forgetGuards();

    actingAs($user->fresh())
        ->get(route('profile.edit'))
        ->assertInertia(fn(Assert $page) => $page->where('locale', 'es'));
});
