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

/**
 * @param  array<string, mixed>  $catalog
 * @return array<string, array<int, string>> Placeholders (`{{name}}` or `:name`) per key, sorted.
 */
function translationPlaceholders(array $catalog, string $pattern): array
{
    $placeholders = [];

    foreach ($catalog as $key => $value) {
        preg_match_all($pattern, (string) $value, $matches);

        $found = array_values(array_unique($matches[0]));

        sort($found);

        $placeholders[(string) $key] = $found;
    }

    return $placeholders;
}

/**
 * @param  array<string, mixed>  $reference
 * @param  array<string, mixed>  $other
 */
function placeholderProblems(string $catalog, string $language, array $reference, array $other, string $pattern): string
{
    $expected = translationPlaceholders($reference, $pattern);
    $actual   = translationPlaceholders($other, $pattern);
    $problems = [];

    foreach ($expected as $key => $placeholders) {
        if (array_key_exists($key, $actual) && $actual[$key] !== $placeholders) {
            $problems[] = "{$catalog} [{$language}] {$key}: expected [" . implode(' ', $placeholders) . '] got [' . implode(' ', $actual[$key]) . ']';
        }
    }

    return implode(PHP_EOL, $problems);
}

test('the front-end catalogs keep the same placeholders in every language', function (string $language): void {
    $problems = placeholderProblems('resources/js/locales', $language, TranslationCatalog::frontend('en'), TranslationCatalog::frontend($language), '/\{\{\s*[A-Za-z0-9_]+\s*\}\}/');

    expect($problems)->toBe('', $problems);
})->with(['pt', 'es']);

test('the server catalogs keep the same placeholders in every language', function (string $language): void {
    $problems = placeholderProblems('lang/*.json', $language, TranslationCatalog::serverJson('en'), TranslationCatalog::serverJson($language), '/:[A-Za-z_]+/');

    foreach (TranslationCatalog::serverPhp('en') as $file => $keys) {
        $problems .= placeholderProblems("lang/{$language}/{$file}", $language, $keys, TranslationCatalog::serverPhp($language)[$file] ?? [], '/:[A-Za-z_]+/');
    }

    expect($problems)->toBe('', $problems);
})->with(['pt', 'es']);

test('the placeholder check reports a renamed placeholder', function (): void {
    $report = placeholderProblems('fixture', 'pt', ['greeting' => 'Hello {{name}}'], ['greeting' => 'Olá {{nome}}'], '/\{\{\s*[A-Za-z0-9_]+\s*\}\}/');

    expect($report)->toContain('greeting')->toContain('{{name}}');
});
