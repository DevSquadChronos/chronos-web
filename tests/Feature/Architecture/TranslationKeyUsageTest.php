<?php

declare(strict_types = 1);

use Tests\Support\TranslationCatalog;

test('every literal translation key used in the front end exists in en.json', function (): void {
    $english = TranslationCatalog::frontend('en');

    $unknown = collect(TranslationCatalog::usedFrontendKeys())
        ->map(fn(array $keys): array => array_values(array_filter($keys, fn(string $key): bool => !array_key_exists($key, $english))))
        ->filter()
        ->map(fn(array $keys, string $file): string => $file . ': ' . implode(', ', $keys))
        ->values()
        ->all();

    expect($unknown)->toBeEmpty(implode(PHP_EOL, $unknown));
});

test('no front-end file builds a translation key from a template literal', function (): void {
    expect(TranslationCatalog::filesWithDynamicKeys())->toBe([]);
});

test('the key scanner finds literal keys in a source string', function (): void {
    $source = "t('common.save'); i18n.t(\"common.close\"); post('/x'); t(`dynamic.\${key}`);";

    preg_match_all('/\bt\(\s*([\'"])([A-Za-z0-9_.\-]+)\1/', $source, $matches);

    expect($matches[2])->toBe(['common.save', 'common.close']);
});

test('the key scanner also finds keys held in labelKey style properties', function (): void {
    $source = "{ value: 'today', labelKey: 'common.period.today' }, { titleKey: \"auth.title\" }";

    preg_match_all('/\b(?:label|title|description|placeholder|message|text)Key\s*:\s*([\'"])([A-Za-z0-9_.\-]+)\1/', $source, $matches);

    expect($matches[2])->toBe(['common.period.today', 'auth.title']);
});
