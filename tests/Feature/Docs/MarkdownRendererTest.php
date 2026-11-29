<?php

declare(strict_types = 1);

use App\Services\Docs\MarkdownRenderer;

test('h2 and h3 headings get anchor ids and are listed, h1 and h4 are not', function (): void {
    $rendered = (new MarkdownRenderer())->render("# Title\n\n## Base URL\n\n### Rate limits\n\n#### Deep\n");

    expect($rendered->headings)->toBe([
        ['id' => 'base-url', 'text' => 'Base URL', 'level' => 2],
        ['id' => 'rate-limits', 'text' => 'Rate limits', 'level' => 3],
    ])
        ->and($rendered->html)->toContain('<h2 id="base-url">')
        ->toContain('<h3 id="rate-limits">')
        ->not->toContain('<h4 id=');
});

test('gfm tables render', function (): void {
    $rendered = (new MarkdownRenderer())->render("| A | B |\n|---|---|\n| 1 | 2 |\n");

    expect($rendered->html)->toContain('<table>')->toContain('<th>A</th>');
});

test('fenced code is wrapped with a language label and a copy button', function (): void {
    $rendered = (new MarkdownRenderer())->render("```bash\ncurl -H \"A: <b>\" example.com\n```\n");

    expect($rendered->html)->toContain('<div class="docs-code" data-language="bash">')
        ->toContain('<span class="docs-code-language">bash</span>')
        ->toContain('data-copy-code')
        ->toContain('<code class="language-bash">')
        ->toContain('&lt;b&gt;');
});

test('the fenced code language label is escaped', function (): void {
    $rendered = (new MarkdownRenderer())->render("```<img/src=x/onerror=alert(1)>\nhi\n```\n");

    expect($rendered->html)->not->toContain('<img')
        ->toContain('<span class="docs-code-language">&lt;img/src=x/onerror=alert(1)&gt;</span>');
});

test('fenced code without a language still renders', function (): void {
    $rendered = (new MarkdownRenderer())->render("```\nplain\n```\n");

    expect($rendered->html)->toContain('data-copy-code')->toContain('plain');
});

test('alert blockquotes become callouts with the marker removed', function (string $marker, string $kind): void {
    $rendered = (new MarkdownRenderer())->render("> [!{$marker}]\n> Be careful.\n");

    expect($rendered->html)->toContain("<blockquote data-callout=\"{$kind}\">")
        ->toContain('Be careful.')
        ->not->toContain('[!');
})->with([
    'warning' => ['WARNING', 'warning'],
    'note'    => ['NOTE', 'note'],
    'tip'     => ['tip', 'tip'],
]);

test('plain blockquotes stay plain', function (): void {
    $rendered = (new MarkdownRenderer())->render("> Just a quote.\n");

    expect($rendered->html)->toContain('<blockquote>')->not->toContain('data-callout');
});

test('raw html and unsafe links are stripped', function (): void {
    $rendered = (new MarkdownRenderer())->render("<script>alert(1)</script>\n\n[x](javascript:alert(1))\n");

    expect($rendered->html)->not->toContain('<script>')->not->toContain('javascript:');
});

describe('dark images', function (): void {
    beforeEach(function (): void {
        $this->imageDirectory = public_path('images/docs/_markdown-test');

        File::ensureDirectoryExists($this->imageDirectory . '/light');
        File::ensureDirectoryExists($this->imageDirectory . '/dark');
        File::put($this->imageDirectory . '/light/both.png', 'light');
        File::put($this->imageDirectory . '/dark/both.png', 'dark');
        File::put($this->imageDirectory . '/light/light-only.png', 'light');
    });

    afterEach(function (): void {
        File::deleteDirectory($this->imageDirectory);
    });

    test('a local image with a dark sibling renders a light and a dark variant', function (): void {
        $rendered = (new MarkdownRenderer())->render('![Card](/images/docs/_markdown-test/light/both.png)');

        expect($rendered->html)
            ->toContain('<img class="docs-image-light" src="/images/docs/_markdown-test/light/both.png" alt="Card" />')
            ->toContain('<img class="docs-image-dark" src="/images/docs/_markdown-test/dark/both.png" alt="Card" />');
    });

    test('a local image without a dark sibling stays a single image', function (): void {
        $rendered = (new MarkdownRenderer())->render('![Card](/images/docs/_markdown-test/light/light-only.png)');

        expect($rendered->html)->toContain('src="/images/docs/_markdown-test/light/light-only.png"')
            ->not->toContain('docs-image-');
    });

    test('an image already in the dark folder is not paired again', function (): void {
        $rendered = (new MarkdownRenderer())->render('![Card](/images/docs/_markdown-test/dark/both.png)');

        expect($rendered->html)->not->toContain('docs-image-');
    });

    test('remote and traversal urls are left alone', function (): void {
        $rendered = (new MarkdownRenderer())->render("![A](https://example.com/light/both.png)\n\n![B](/images/docs/_markdown-test/../_markdown-test/light/both.png)");

        expect($rendered->html)->not->toContain('docs-image-');
    });
});
