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
        return self::collapsePlurals(self::frontendRaw($language));
    }

    /**
     * Front-end entries of one language exactly as stored, plural forms included. The English catalog only holds
     * what differs from the key: plural forms and the explicit keys kept for ambiguous English text.
     *
     * @return array<string, mixed>
     */
    public static function frontendRaw(string $language): array
    {
        return self::decode(resource_path("js/locales/{$language}.json"));
    }

    /** The English text a front-end entry stands for: its English override, or the key itself (minus any plural suffix). */
    public static function englishFor(string $key): string
    {
        $english = self::frontendRaw('en');

        return (string) ($english[$key] ?? preg_replace(self::PLURAL_SUFFIX, '', $key));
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

    /** Matches one quoted string literal; the `single` or `double` group holds its body. */
    public const STRING_LITERAL = '\'(?<single>(?:[^\'\\\\\n]|\\\\.)*)\'|"(?<double>(?:[^"\\\\\n]|\\\\.)*)"';

    /**
     * Keys written as string literals where the front end translates them: `t('...')`, `*Key: '...'` properties,
     * `i18nKey="..."` and the values of `const *_KEYS` / `const *Keys` declarations, indexed by file.
     *
     * @return array<string, array<int, string>>
     */
    public static function usedFrontendKeys(): array
    {
        $used = [];

        foreach (self::scriptFiles() as $file) {
            $source = (string) file_get_contents($file);
            $keys   = [
                ...self::literalsMatching('/\bt\(\s*(?:' . self::STRING_LITERAL . ')/', $source),
                ...self::literalsMatching('/\b(?:label|title|description|name|action|eyebrow|rate|heading|placeholder|message|text|hint)Key\s*[:=]\s*(?:' . self::STRING_LITERAL . ')/', $source),
                ...self::literalsMatching('/\bi18nKey\s*=\s*(?:' . self::STRING_LITERAL . ')/', $source),
                ...self::constantKeyValues($source),
            ];

            if ($keys !== []) {
                $used[str_replace(base_path() . '/', '', $file)] = array_values(array_unique($keys));
            }
        }

        return $used;
    }

    /**
     * Sentences written as string literals where the server translates them: `__('...')`, `trans('...')`,
     * `trans_choice('...')` and `@lang('...')`, indexed by file. A literal shaped like `validation.required` names a
     * key of a framework PHP language file, not a sentence of the JSON catalogs, so it is left out.
     *
     * @return array<string, array<int, string>>
     */
    public static function usedServerKeys(): array
    {
        $used = [];

        foreach (self::serverSourceFiles() as $file) {
            $keys = array_values(array_unique(array_filter(
                self::serverLiteralsMatching((string) file_get_contents($file)),
                fn(string $key): bool => !self::isPhpFileKey($key),
            )));

            if ($keys !== []) {
                $used[str_replace(base_path() . '/', '', $file)] = $keys;
            }
        }

        return $used;
    }

    /**
     * The unescaped first-argument string literal of every server translation call in a PHP or Blade source.
     *
     * @return array<int, string>
     */
    public static function serverLiteralsMatching(string $source): array
    {
        $texts = [];

        if (preg_match_all('/(?<![\w>:$])(?:__|trans|trans_choice|@lang)\(\s*(?:' . self::STRING_LITERAL . ')\s*[,)]/', $source, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $text = ($match['single'] ?? '') !== ''
                    ? preg_replace('/\\\\([\'\\\\])/', '$1', $match['single'])
                    : stripcslashes($match['double'] ?? '');

                if ($text !== '') {
                    $texts[] = $text;
                }
            }
        }

        return $texts;
    }

    /**
     * Catalog keys of context translations, `<English text>_<context>`, written as `t('Active', { context: 'status' })`
     * or as a `labelKey` / `labelContext` pair, indexed by file.
     *
     * @return array<string, array<int, string>>
     */
    public static function usedContextKeys(): array
    {
        $used = [];

        foreach (self::scriptFiles() as $file) {
            $source = (string) file_get_contents($file);
            $keys   = [];

            $patterns = [
                '/\bt\(\s*(?:' . self::STRING_LITERAL . ')\s*,\s*\{[^{}]*?\bcontext:\s*\'(?<context>\w+)\'/',
                '/\blabelKey:\s*(?:' . self::STRING_LITERAL . ')\s*,\s*labelContext:\s*\'(?<context>\w+)\'/',
            ];

            foreach ($patterns as $pattern) {
                if (preg_match_all($pattern, $source, $matches, PREG_SET_ORDER)) {
                    foreach ($matches as $match) {
                        $text   = ($match['single'] ?? '') !== '' ? $match['single'] : ($match['double'] ?? '');
                        $keys[] = stripcslashes($text) . '_' . $match['context'];
                    }
                }
            }

            if ($keys !== []) {
                $used[str_replace(base_path() . '/', '', $file)] = array_values(array_unique($keys));
            }
        }

        return $used;
    }

    /**
     * Every string literal in the front-end source, so a catalog entry nobody references can be found.
     *
     * @return array<string, true> Literal text as a key.
     */
    public static function allStringLiterals(): array
    {
        $literals = [];

        foreach (self::scriptFiles() as $file) {
            foreach (self::literalsMatching('/' . self::STRING_LITERAL . '/', (string) file_get_contents($file)) as $text) {
                $literals[$text] = true;
            }
        }

        return $literals;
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

    /**
     * String values of constants named `*_KEYS` / `*Keys`, which map a value to the key translated at render time.
     *
     * @return array<int, string>
     */
    public static function constantKeyValues(string $source): array
    {
        $keys = [];

        if (preg_match_all('/\b(?:const|let|var)\s+[A-Za-z_]*(?:KEYS|Keys)\b[^=\n]*=\s*[\{\[](.*?)\n[ \t]*[\}\]]/s', $source, $blocks)) {
            foreach ($blocks[1] as $block) {
                $keys = [...$keys, ...self::literalsMatching('/:\s*(?:' . self::STRING_LITERAL . ')/', $block)];
            }
        }

        return $keys;
    }

    /**
     * The unescaped text of the string literal captured by each match.
     *
     * @return array<int, string>
     */
    public static function literalsMatching(string $pattern, string $source): array
    {
        $texts = [];

        if (preg_match_all($pattern, $source, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $text = ($match['single'] ?? '') !== '' ? $match['single'] : ($match['double'] ?? '');

                if ($text !== '') {
                    $texts[] = stripcslashes($text);
                }
            }
        }

        return $texts;
    }

    /** A literal such as `validation.required` or `auth.failed` points into a framework PHP language file. */
    private static function isPhpFileKey(string $key): bool
    {
        return (bool) preg_match('/^[a-z_]+(?:\.[a-z0-9_*]+)+$/', $key);
    }

    /** @return array<int, string> */
    private static function serverSourceFiles(): array
    {
        $files = [];

        foreach ([app_path(), resource_path('views'), base_path('routes')] as $directory) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));

            /** @var SplFileInfo $file */
            foreach ($iterator as $file) {
                if (str_ends_with($file->getPathname(), '.php')) {
                    $files[] = $file->getPathname();
                }
            }
        }

        sort($files);

        return $files;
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
