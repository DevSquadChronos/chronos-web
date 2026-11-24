<?php

declare(strict_types = 1);

use App\Enums\Language;
use App\Models\User;
use Illuminate\Support\Facades\DB;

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
