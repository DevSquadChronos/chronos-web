<?php

declare(strict_types = 1);

use App\Enums\Language;
use App\Models\User;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

test('the preferred locale is the language the member saved', function (Language $language): void {
    $user = User::factory()->speaking($language)->create();

    expect($user->preferredLocale())->toBe($language->value);
})->with([
    'portuguese' => [Language::Pt],
    'spanish'    => [Language::Es],
    'english'    => [Language::En],
]);

test('an unsupported stored language reads as english', function (): void {
    $user = User::factory()->create();

    DB::table('users')->where('id', $user->id)->update(['language' => 'fr']);

    $stored = $user->fresh();

    expect($stored->language)->toBe(Language::En)
        ->and($stored->preferredLocale())->toBe('en');
});

test('a portuguese member gets the invalid language message in portuguese', function (): void {
    $user = User::factory()->speaking(Language::Pt)->create();

    actingAs($user)
        ->from(route('language.edit'))
        ->patch(route('language.update'), ['language' => 'fr'])
        ->assertSessionHasErrors(['language' => 'O idioma selecionado é inválido.']);

    expect($user->fresh()->language)->toBe(Language::Pt);
});
