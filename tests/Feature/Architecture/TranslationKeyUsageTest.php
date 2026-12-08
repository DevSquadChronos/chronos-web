<?php

declare(strict_types = 1);

use Tests\Support\TranslationCatalog;

/** A key is translated when its catalog has it, or one of its plural forms. */
function hasTranslation(array $catalog, string $key): bool
{
    return array_key_exists($key, $catalog) || array_key_exists($key . '_other', $catalog);
}

test('every literal translation key used in the front end is translated in Portuguese and Spanish', function (string $language): void {
    $catalog = TranslationCatalog::frontendRaw($language);

    $unknown = collect(TranslationCatalog::usedFrontendKeys())
        ->map(fn(array $keys): array => array_values(array_filter($keys, fn(string $key): bool => !hasTranslation($catalog, $key))))
        ->filter()
        ->map(fn(array $keys, string $file): string => $file . ': ' . implode(', ', $keys))
        ->values()
        ->all();

    expect($unknown)->toBeEmpty(implode(PHP_EOL, $unknown));
})->with(['pt', 'es']);

test('every context translation used in the front end is translated in Portuguese and Spanish', function (string $language): void {
    $catalog = TranslationCatalog::frontendRaw($language);

    $unknown = collect(TranslationCatalog::usedContextKeys())
        ->map(fn(array $keys): array => array_values(array_filter($keys, fn(string $key): bool => !hasTranslation($catalog, $key))))
        ->filter()
        ->map(fn(array $keys, string $file): string => $file . ': ' . implode(', ', $keys))
        ->values()
        ->all();

    expect($unknown)->toBeEmpty(implode(PHP_EOL, $unknown));
})->with(['pt', 'es']);

test('every literal sentence the server translates is translated in Portuguese and Spanish', function (string $language): void {
    $catalog = TranslationCatalog::serverJson($language);

    $unknown = collect(TranslationCatalog::usedServerKeys())
        ->map(fn(array $keys): array => array_values(array_filter($keys, fn(string $key): bool => !array_key_exists($key, $catalog))))
        ->filter()
        ->map(fn(array $keys, string $file): string => $file . ': ' . implode(', ', $keys))
        ->values()
        ->all();

    expect($unknown)->toBeEmpty("lang/{$language}.json lacks sentences the server translates:" . PHP_EOL . implode(PHP_EOL, $unknown));
})->with(['pt', 'es']);

test('every front-end catalog entry is used by the front end', function (string $language): void {
    $used = TranslationCatalog::allStringLiterals();

    foreach (TranslationCatalog::usedContextKeys() as $keys) {
        $used += array_fill_keys($keys, true);
    }

    $unused = array_values(array_filter(
        array_keys(TranslationCatalog::frontend($language)),
        fn(string $key): bool => !array_key_exists($key, $used),
    ));

    expect($unused)->toBeEmpty("{$language}.json has entries no source file references: " . implode(', ', $unused));
})->with(['pt', 'es']);

test('every English override belongs to a key the other catalogs have', function (): void {
    $portuguese = TranslationCatalog::frontendRaw('pt');

    $orphans = array_values(array_filter(
        array_keys(TranslationCatalog::frontendRaw('en')),
        fn(string $key): bool => !array_key_exists($key, $portuguese),
    ));

    expect($orphans)->toBeEmpty('en.json has entries pt.json lacks: ' . implode(', ', $orphans));
});

test('no front-end file builds a translation key from a template literal', function (): void {
    expect(TranslationCatalog::filesWithDynamicKeys())->toBeEmpty();
});

test('the key scanner finds literal keys, including text with quotes and punctuation', function (): void {
    $source = <<<'JS'
    t('Save'); i18n.t("Don't stop. Really: now"); post('/x'); t(`dynamic.${key}`); t('It\'s done');
    JS;

    expect(TranslationCatalog::literalsMatching('/\bt\(\s*(?:' . TranslationCatalog::STRING_LITERAL . ')/', $source))
        ->toBe(['Save', "Don't stop. Really: now", "It's done"]);
});

test('the key scanner also finds keys held in Key style properties and constants', function (): void {
    $source = <<<'JS'
    { value: 'today', labelKey: 'Today' }, { titleKey: "Sign in" }
    const FLAG_LABEL_KEYS = {
        low: 'Low activity',
        high: 'High activity',
    };
    JS;

    expect(TranslationCatalog::literalsMatching('/\b(?:label|title|description|name|action|eyebrow|rate|heading|placeholder|message|text|hint)Key\s*[:=]\s*(?:' . TranslationCatalog::STRING_LITERAL . ')/', $source))
        ->toBe(['Today', 'Sign in'])
        ->and(TranslationCatalog::constantKeyValues($source))->toBe(['Low activity', 'High activity']);
});

test('the context scanner finds a context on a call and on a labelKey pair', function (): void {
    $source = "t('Active', { context: 'status' }); t('{{count}} selected', {\n context: 'screencasts',\n count });\n{ labelKey: 'Idle', labelContext: 'column' }";

    preg_match_all('/\bt\(\s*(?:' . TranslationCatalog::STRING_LITERAL . ')\s*,\s*\{[^{}]*?\bcontext:\s*\'(?<context>\w+)\'/', $source, $calls);
    preg_match('/\blabelKey:\s*(?:' . TranslationCatalog::STRING_LITERAL . ')\s*,\s*labelContext:\s*\'(?<context>\w+)\'/', $source, $pair);

    expect($calls['context'])->toBe(['status', 'screencasts'])
        ->and($pair['context'])->toBe('column');
});

test('the server scanner finds literal sentences in translation calls, with quotes, placeholders and Blade', function (): void {
    $source = <<<'PHP'
    __('Token created'); __("Don't stop"); __('It\'s done'); __(':name disconnected', ['name' => $name]);
    trans('Saved.'); trans_choice(':count tasks', $count); @lang('Hello'); __($variable); __('validation.required');
    $this->__('not a call'); Foo::__('not a call either'); __('a' . $b);
    PHP;

    expect(TranslationCatalog::serverLiteralsMatching($source))
        ->toBe(['Token created', "Don't stop", "It's done", ':name disconnected', 'Saved.', ':count tasks', 'Hello', 'validation.required']);
});
