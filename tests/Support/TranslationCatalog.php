<?php

declare(strict_types = 1);

namespace Tests\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/** Reads the server and front-end translation catalogs so tests can compare them. */
class TranslationCatalog
{
    /** @var array<int, string> */
    public const LANGUAGES = ['en', 'pt', 'es'];

    private const PLURAL_SUFFIX = '/_(zero|one|two|few|many|other)$/';

    /**
     * Flattens a nested catalog into dotted keys.
     *
     * @param  array<string, mixed>  $tree
     * @return array<string, mixed>
     */
    public static function flatten(array $tree, string $prefix = ''): array
    {
        $flat = [];

        foreach ($tree as $key => $value) {
            if (is_array($value)) {
                $flat += self::flatten($value, $prefix . $key . '.');

                continue;
            }

            $flat[$prefix . $key] = $value;
        }

        return $flat;
    }

    /**
     * Collapses i18next plural forms (`hours_one`, `hours_other`) into one key,
     * because the plural categories a language needs differ per language.
     *
     * @param  array<string, mixed>  $flat
     * @return array<string, mixed>
     */
    public static function collapsePlurals(array $flat): array
    {
        $collapsed = [];

        foreach ($flat as $key => $value) {
            $base = preg_replace(self::PLURAL_SUFFIX, '', (string) $key);

            if (!array_key_exists($base, $collapsed) || $value === '') {
                $collapsed[$base] = $value;
            }
        }

        return $collapsed;
    }

    /** @return array<string, mixed> Front-end keys of one language, plural forms collapsed. */
    public static function frontend(string $language): array
    {
        return self::collapsePlurals(self::flatten(self::decode(resource_path("js/locales/{$language}.json"))));
    }

    /** @return array<string, mixed> Server sentence keys of one language. */
    public static function serverJson(string $language): array
    {
        return self::decode(lang_path("{$language}.json"));
    }

    /**
     * Flattened keys of each framework PHP language file, indexed by file name.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function serverPhp(string $language): array
    {
        $files = glob(lang_path("{$language}/*.php")) ?: [];
        $keys  = [];

        foreach ($files as $file) {
            $keys[basename($file)] = self::flatten(require $file);
        }

        ksort($keys);

        return $keys;
    }

    /**
     * Keys in `$reference` that `$other` lacks, and the reverse.
     *
     * @param  array<string, mixed>  $reference
     * @param  array<string, mixed>  $other
     * @return array{missing: array<int, string>, extra: array<int, string>}
     */
    public static function diff(array $reference, array $other): array
    {
        return [
            'missing' => array_values(array_diff(array_keys($reference), array_keys($other))),
            'extra'   => array_values(array_diff(array_keys($other), array_keys($reference))),
        ];
    }

    /**
     * Literal keys passed to `t('...')`, `i18n.t('...')` or `i18next.t('...')`, indexed by file.
     *
     * @return array<string, array<int, string>>
     */
    public static function usedFrontendKeys(): array
    {
        $used = [];

        foreach (self::scriptFiles() as $file) {
            $source = (string) file_get_contents($file);
            $keys   = [];

            if (preg_match_all('/\bt\(\s*([\'"])([A-Za-z0-9_.\-]+)\1/', $source, $calls)) {
                $keys = [...$keys, ...$calls[2]];
            }

            if (preg_match_all('/\b(?:label|title|description|placeholder|message|text)Key\s*:\s*([\'"])([A-Za-z0-9_.\-]+)\1/', $source, $properties)) {
                $keys = [...$keys, ...$properties[2]];
            }

            if (preg_match_all('/\bi18nKey\s*=\s*([\'"])([A-Za-z0-9_.\-]+)\1/', $source, $components)) {
                $keys = [...$keys, ...$components[2]];
            }

            if ($keys !== []) {
                $used[str_replace(base_path() . '/', '', $file)] = array_values(array_unique($keys));
            }
        }

        return $used;
    }

    /**
     * String literals shaped like a translation key (`<namespace>.<path>`), wherever they appear, so keys held in
     * maps or variables are checked too.
     *
     * @param  array<int, string>  $namespaces
     * @return array<string, array<int, string>>
     */
    public static function keyShapedLiterals(array $namespaces): array
    {
        $pattern = '/([\'"])((?:' . implode('|', array_map('preg_quote', $namespaces)) . ')\.[A-Za-z0-9_.]+)\1/';
        $used    = [];

        foreach (self::scriptFiles() as $file) {
            if (preg_match_all($pattern, (string) file_get_contents($file), $matches)) {
                $used[str_replace(base_path() . '/', '', $file)] = array_values(array_unique($matches[2]));
            }
        }

        return $used;
    }

    /**
     * Files that build a translation key with a template literal, which no check can verify.
     *
     * @return array<int, string>
     */
    public static function filesWithDynamicKeys(): array
    {
        return array_values(array_map(
            fn(string $file): string => str_replace(base_path() . '/', '', $file),
            array_filter(self::scriptFiles(), fn(string $file): bool => (bool) preg_match('/\bt\(\s*`/', (string) file_get_contents($file))),
        ));
    }

    /** @return array<int, string> */
    private static function scriptFiles(): array
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(resource_path('js'), FilesystemIterator::SKIP_DOTS),
        );
        $files = [];

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            $path = $file->getPathname();

            if (preg_match('/\.(ts|tsx)$/', $path) && !str_contains($path, '/routes/') && !str_contains($path, '/actions/') && !str_contains($path, '/wayfinder/')) {
                $files[] = $path;
            }
        }

        sort($files);

        return $files;
    }

    /** @return array<string, mixed> */
    private static function decode(string $path): array
    {
        return json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    }
}
