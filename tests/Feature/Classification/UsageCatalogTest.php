<?php

declare(strict_types = 1);

/**
 * @return array<string, array<int, array{group: string, category: string, entry: string}>>
 */
function catalogEntries(string $kind): array
{
    $entries = [];

    foreach (['productive', 'unproductive'] as $group) {
        foreach (config("usage_classification.$group") as $category => $lists) {
            foreach ($lists[$kind] as $entry) {
                $entries[$entry][] = ['group' => $group, 'category' => $category, 'entry' => $entry];
            }
        }
    }

    return $entries;
}

test('both groups define at least one category', function (): void {
    expect(config('usage_classification.productive'))->not->toBeEmpty()
        ->and(config('usage_classification.unproductive'))->not->toBeEmpty();
});

test('the catalog covers the categories named in the ticket', function (): void {
    expect(array_keys(config('usage_classification.unproductive')))
        ->toContain('social-media', 'streaming', 'games', 'online-shopping', 'news')
        ->and(array_keys(config('usage_classification.productive')))
        ->toContain('development-tools', 'office-documents', 'work-communication', 'project-management');
});

test('every category lists sites and apps', function (string $group): void {
    foreach (config("usage_classification.$group") as $category => $lists) {
        expect($lists)->toHaveKeys(['sites', 'apps'], "$group.$category");
    }
})->with(['productive', 'unproductive']);

test('an app or site belongs to exactly one category', function (string $kind): void {
    $duplicated = array_filter(catalogEntries($kind), fn(array $occurrences): bool => count($occurrences) > 1);

    expect(array_keys($duplicated))->toBeEmpty();
})->with(['sites', 'apps']);

test('site entries are bare lowercase domains', function (): void {
    foreach (array_keys(catalogEntries('sites')) as $domain) {
        expect($domain)
            ->toBe(str()->of($domain)->trim()->lower()->toString())
            ->not->toContain('://')
            ->not->toContain('/')
            ->not->toContain(':')
            ->not->toStartWith('www.')
            ->not->toEndWith('.');
    }
});

test('app entries are trimmed lowercase names', function (): void {
    foreach (array_keys(catalogEntries('apps')) as $name) {
        expect($name)->toBe(str()->of($name)->trim()->lower()->toString())->not->toBeEmpty();
    }
});
