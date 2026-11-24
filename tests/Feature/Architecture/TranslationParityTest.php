<?php

declare(strict_types = 1);

use Tests\Support\TranslationCatalog;

/**
 * @param  array<string, mixed>  $reference
 * @param  array<string, mixed>  $other
 */
function parityProblems(string $catalog, string $language, array $reference, array $other): string
{
    $diff     = TranslationCatalog::diff($reference, $other);
    $problems = [];

    if ($diff['missing'] !== []) {
        $problems[] = "{$catalog} [{$language}] is missing: " . implode(', ', $diff['missing']);
    }

    if ($diff['extra'] !== []) {
        $problems[] = "{$catalog} [{$language}] has keys English lacks: " . implode(', ', $diff['extra']);
    }

    $empty = array_keys(array_filter($other, fn(mixed $value): bool => $value === ''));

    if ($empty !== []) {
        $problems[] = "{$catalog} [{$language}] has empty values: " . implode(', ', $empty);
    }

    return implode(PHP_EOL, $problems);
}

test('the front-end catalogs have the same keys in every language', function (string $language): void {
    $problems = parityProblems('resources/js/locales', $language, TranslationCatalog::frontend('en'), TranslationCatalog::frontend($language));

    expect($problems)->toBe('', $problems);
})->with(['pt', 'es']);

test('the server sentence catalogs have the same keys in every language', function (string $language): void {
    $problems = parityProblems('lang/*.json', $language, TranslationCatalog::serverJson('en'), TranslationCatalog::serverJson($language));

    expect($problems)->toBe('', $problems);
})->with(['pt', 'es']);

test('the framework language files have the same files and keys in every language', function (string $language): void {
    $english = TranslationCatalog::serverPhp('en');
    $other   = TranslationCatalog::serverPhp($language);

    $fileDiff = TranslationCatalog::diff($english, $other);

    expect($fileDiff)->toBe(['missing' => [], 'extra' => []], "lang/{$language} files differ from lang/en");

    $problems = collect($english)
        ->map(fn(array $keys, string $file): string => parityProblems("lang/{$language}/{$file}", $language, $keys, $other[$file]))
        ->filter()
        ->implode(PHP_EOL);

    expect($problems)->toBe('', $problems);
})->with(['pt', 'es']);

test('plural forms collapse so languages with different plural categories stay comparable', function (): void {
    $english    = TranslationCatalog::collapsePlurals(['hours_one' => '1 hour', 'hours_other' => '{{count}} hours']);
    $portuguese = TranslationCatalog::collapsePlurals(['hours_one' => '1 hora', 'hours_many' => 'muitas horas', 'hours_other' => '{{count}} horas']);

    expect(array_keys($english))->toBe(['hours'])
        ->and(array_keys($portuguese))->toBe(['hours']);
});

test('the parity check reports a missing, an extra and an empty key', function (): void {
    $english = ['common.save' => 'Save', 'common.close' => 'Close', 'common.open' => 'Open'];
    $other   = ['common.save' => 'Salvar', 'common.close' => '', 'common.extra' => 'Extra'];

    $report = parityProblems('fixture', 'pt', $english, $other);

    expect($report)->toContain('is missing: common.open')
        ->and($report)->toContain('has keys English lacks: common.extra')
        ->and($report)->toContain('has empty values: common.close');
});
