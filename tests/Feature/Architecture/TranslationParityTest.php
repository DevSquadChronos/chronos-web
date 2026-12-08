<?php

declare(strict_types = 1);

use Tests\Support\TranslationCatalog;

/**
 * Portuguese is the reference: English is the key itself, so the catalogs are compared with each other.
 *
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
        $problems[] = "{$catalog} [{$language}] has keys Portuguese lacks: " . implode(', ', $diff['extra']);
    }

    $empty = array_keys(array_filter($other, fn(mixed $value): bool => $value === ''));

    if ($empty !== []) {
        $problems[] = "{$catalog} [{$language}] has empty values: " . implode(', ', $empty);
    }

    return implode(PHP_EOL, $problems);
}

test('the front-end catalogs have the same keys in Portuguese and Spanish', function (): void {
    $problems = parityProblems('resources/js/locales', 'es', TranslationCatalog::frontend('pt'), TranslationCatalog::frontend('es'));

    expect($problems)->toBe('', $problems);
});

test('the front-end English catalog only holds what differs from the key', function (): void {
    $redundant = array_keys(array_filter(
        TranslationCatalog::frontendRaw('en'),
        fn(mixed $value, string $key): bool => $value === preg_replace('/_(zero|one|two|few|many|other)$/', '', $key),
        ARRAY_FILTER_USE_BOTH,
    ));

    expect($redundant)->toBeEmpty('en.json repeats its key: ' . implode(', ', $redundant));
});

test('the server sentence catalogs have the same keys in Portuguese and Spanish', function (): void {
    $problems = parityProblems('lang/*.json', 'es', TranslationCatalog::serverJson('pt'), TranslationCatalog::serverJson('es'));

    expect($problems)->toBe('', $problems);
});

test('there is no server English sentence catalog, the key is the English text', function (): void {
    expect(file_exists(lang_path('en.json')))->toBeFalse();
});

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
    $portuguese = ['Save' => 'Salvar', 'Close' => 'Fechar', 'Open' => 'Abrir'];
    $spanish    = ['Save' => 'Guardar', 'Close' => '', 'Extra' => 'Extra'];

    $report = parityProblems('fixture', 'es', $portuguese, $spanish);

    expect($report)->toContain('is missing: Open')
        ->and($report)->toContain('has keys Portuguese lacks: Extra')
        ->and($report)->toContain('has empty values: Close');
});

/** @return array<int, string> The sorted, unique placeholders (`{{name}}` or `:name`) found in a text. */
function placeholdersIn(string $text, string $pattern): array
{
    preg_match_all($pattern, $text, $matches);

    $found = array_values(array_unique($matches[0]));

    sort($found);

    return $found;
}

/**
 * Every value must keep the placeholders of the English text it translates.
 *
 * @param  array<string, mixed>  $entries  Entries keyed by English text (or by an explicit key).
 * @param  callable(string): string  $english  The English text of a key.
 */
function placeholderProblems(string $catalog, string $language, array $entries, callable $english, string $pattern): string
{
    $problems = [];

    foreach ($entries as $key => $value) {
        $expected = placeholdersIn($english((string) $key), $pattern);
        $actual   = placeholdersIn((string) $value, $pattern);

        if ($actual !== $expected) {
            $problems[] = "{$catalog} [{$language}] {$key}: expected [" . implode(' ', $expected) . '] got [' . implode(' ', $actual) . ']';
        }
    }

    return implode(PHP_EOL, $problems);
}

test('the front-end catalogs keep the placeholders of the English text', function (string $language): void {
    $problems = placeholderProblems('resources/js/locales', $language, TranslationCatalog::frontendRaw($language), TranslationCatalog::englishFor(...), '/\{\{\s*[A-Za-z0-9_]+\s*\}\}/');

    expect($problems)->toBe('', $problems);
})->with(['pt', 'es']);

test('the server catalogs keep the placeholders of the English text', function (string $language): void {
    $problems = placeholderProblems('lang/*.json', $language, TranslationCatalog::serverJson($language), fn(string $key): string => $key, '/:[A-Za-z_]+/');

    foreach (TranslationCatalog::serverPhp('en') as $file => $keys) {
        $problems .= placeholderProblems("lang/{$language}/{$file}", $language, TranslationCatalog::serverPhp($language)[$file] ?? [], fn(string $key): string => (string) $keys[$key], '/:[A-Za-z_]+/');
    }

    expect($problems)->toBe('', $problems);
})->with(['pt', 'es']);

test('the placeholder check reports a renamed placeholder', function (): void {
    $report = placeholderProblems('fixture', 'pt', ['Hello {{name}}' => 'Olá {{nome}}'], fn(string $key): string => $key, '/\{\{\s*[A-Za-z0-9_]+\s*\}\}/');

    expect($report)->toContain('Hello {{name}}')->toContain('{{name}}');
});
