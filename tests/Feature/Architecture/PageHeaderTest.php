<?php

declare(strict_types = 1);

/**
 * Admin pages render their title through the shared PageHeader / PageTitle
 * component, and padding lives only in AppSidebarLayout. Auth, onboarding and
 * invitation pages keep their own layouts.
 *
 * @return array<int, string>
 */
//
function adminPagePaths(): array
{
    $excludedFolders = ['auth', 'onboarding', 'invitations', 'errors', 'docs'];
    $pagesDirectory  = resource_path('js/pages');

    return collect(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pagesDirectory, FilesystemIterator::SKIP_DOTS)))
        ->map(fn(SplFileInfo $file) => $file->getPathname())
        ->filter(fn(string $path) => str_ends_with($path, '.tsx'))
        ->reject(fn(string $path) => in_array(explode('/', str_replace($pagesDirectory . '/', '', $path))[0], $excludedFolders, true))
        ->values()
        ->all();
}

test('there are admin pages to check', function (): void {
    expect(count(adminPagePaths()))->toBeGreaterThan(10);
});

test('no admin page renders its own h1', function (): void {
    $pagesWithOwnHeading = collect(adminPagePaths())
        ->filter(fn(string $path) => str_contains((string) file_get_contents($path), '<h1'))
        ->map(fn(string $path) => str_replace(base_path() . '/', '', $path))
        ->values()
        ->all();

    expect($pagesWithOwnHeading)->toBeEmpty();
});

test('no admin page sets its own page-level padding', function (): void {
    $pagesWithOwnPadding = collect(adminPagePaths())
        ->filter(function (string $path): bool {
            preg_match('/<Head\b[^>]*\/>\s*<div className="([^"]*)"/s', (string) file_get_contents($path), $matches);

            return isset($matches[1]) && preg_match('/(^|\s)p[xytblr]?-\d/', $matches[1]) === 1;
        })
        ->map(fn(string $path) => str_replace(base_path() . '/', '', $path))
        ->values()
        ->all();

    expect($pagesWithOwnPadding)->toBeEmpty();
});

test('the settings layouts render their title through the shared page header', function (string $layout): void {
    $layoutSource = (string) file_get_contents(resource_path($layout));

    expect($layoutSource)->toContain('<PageHeader')
        ->and($layoutSource)->not->toContain('<h1');
})->with(['js/layouts/settings/layout.tsx', 'js/layouts/organization-settings/layout.tsx']);

test('the shared page header renders the single page h1', function (): void {
    $pageHeader      = (string) file_get_contents(resource_path('js/components/page-header.tsx'));
    $dashboardHeader = (string) file_get_contents(resource_path('js/components/dashboard/dashboard-header.tsx'));

    expect(substr_count($pageHeader, '<h1'))->toBe(1)
        ->and($dashboardHeader)->not->toContain('<h1');
});
