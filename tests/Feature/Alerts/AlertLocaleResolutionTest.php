<?php

declare(strict_types = 1);

use App\Enums\Language;
use App\Models\Alert;

test('returns the variant for the language', function (): void {
    $alert = new Alert([
        'name'                 => 'Check-in',
        'message'              => 'Hello',
        'name_translations'    => ['pt' => 'Verificação', 'es' => 'Revisión'],
        'message_translations' => ['pt' => 'Olá', 'es' => 'Hola'],
    ]);

    expect($alert->nameFor(Language::Pt))->toBe('Verificação')
        ->and($alert->messageFor(Language::Es))->toBe('Hola');
});

test('English always resolves to the default text', function (): void {
    $alert = new Alert(['name' => 'Check-in', 'message' => 'Hello', 'name_translations' => ['pt' => 'Verificação']]);

    expect($alert->nameFor(Language::En))->toBe('Check-in')
        ->and($alert->messageFor(Language::En))->toBe('Hello');
});

test('falls back to the default text for a missing, blank or null variant', function (?array $translations): void {
    $alert = new Alert(['name' => 'Check-in', 'message' => 'Hello', 'name_translations' => $translations, 'message_translations' => $translations]);

    expect($alert->nameFor(Language::Pt))->toBe('Check-in')
        ->and($alert->messageFor(Language::Pt))->toBe('Hello');
})->with([
    'null column'  => [null],
    'other locale' => [['es' => 'Revisión']],
    'blank'        => [['pt' => '   ']],
]);
