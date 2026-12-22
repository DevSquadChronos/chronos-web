<?php

declare(strict_types = 1);

namespace App\Services\Docs;

use App\DTO\Docs\DocsPage;
use Illuminate\Support\Facades\Cache;

/**
 * The flat entry list the docs search box indexes in the browser: one entry per page intro and per `##` / `###`
 * heading, so a hit can link to the part of the page that matched. Cached until a page file changes.
 */
class DocsSearchIndex
{
    /**
     * Bump when the entry shape or the text extraction changes, so deploys that keep the page files' modified
     * times (git pull, self-hosting) stop serving the old payload.
     */
    private const int VERSION = 3;

    public function __construct(private readonly MarkdownRenderer $renderer) {}

    /**
     * @return list<array{id: string, section: string, page: string, heading: string|null, subheading: string|null, text: string, url: string}>
     */
    public function entries(DocsCollection $collection): array
    {
        $key = sprintf('docs.search-index.v%d.%s.%s', self::VERSION, $collection->key, hash('sha256', $collection->fingerprint() . config('app.url')));

        return Cache::remember($key, now()->addDay(), fn(): array => array_values($collection->pages()
            ->flatMap(fn(DocsPage $page): array => $this->sections($page, $collection->pageUrl($page), $this->renderer->render($page->body)->html))
            ->all()));
    }

    /**
     * A `###` entry also carries the `##` it sits under.
     *
     * @return list<array{id: string, section: string, page: string, heading: string|null, subheading: string|null, text: string, url: string}>
     */
    private function sections(DocsPage $page, string $url, string $html): array
    {
        $parts = preg_split('/<h([23]) id="([^"]+)">(.*?)<\/h[23]>/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];

        $entries = [$this->entry($page, $url, null, null, null, $parts[0])];
        $heading = null;

        for ($position = 1, $partCount = count($parts); $position < $partCount; $position += 4) {
            $level = $parts[$position];
            $title = $this->plainText($parts[$position + 2]);

            if ($level === '2') {
                $heading = $title;
            }

            $entries[] = $this->entry($page, $url, $parts[$position + 1], $level === '2' ? $title : $heading, $level === '3' ? $title : null, $parts[$position + 3] ?? '');
        }

        return array_values(array_filter($entries, fn(array $entry): bool => !is_null($entry['heading']) || $entry['text'] !== ''));
    }

    /**
     * The intro entry starts with the page description, which the page shows under its title.
     *
     * @return array{id: string, section: string, page: string, heading: string|null, subheading: string|null, text: string, url: string}
     */
    private function entry(DocsPage $page, string $url, ?string $anchor, ?string $heading, ?string $subheading, string $html): array
    {
        $isIntro = is_null($anchor);

        return [
            'id'         => $isIntro ? $page->slug : "{$page->slug}#{$anchor}",
            'section'    => $page->section,
            'page'       => $page->title,
            'heading'    => $heading,
            'subheading' => $subheading,
            'text'       => $isIntro ? trim("{$page->description} {$this->plainText($html)}") : $this->plainText($html),
            'url'        => $isIntro ? $url : "{$url}#{$anchor}",
        ];
    }

    /**
     * Drops the heading permalinks and the code blocks' language label and copy button, which are page chrome.
     */
    private function plainText(string $html): string
    {
        $text = str($html)
            ->replaceMatches('/<a[^>]*class="docs-anchor"[^>]*>.*?<\/a>/s', '')
            ->replaceMatches('/<div class="docs-code-header">.*?<\/div>/s', '')
            ->replaceMatches('/<\/(p|li|td|th|tr|div|h[1-6]|pre|blockquote)>/', '$0 ')
            ->stripTags()
            ->toString();

        return str(html_entity_decode($text))->squish()->toString();
    }
}
