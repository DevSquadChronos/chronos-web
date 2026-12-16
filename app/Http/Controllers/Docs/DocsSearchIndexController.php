<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Docs;

use App\DTO\Docs\DocsPage;
use App\Services\Docs\DocsRegistry;
use App\Services\Docs\MarkdownRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class DocsSearchIndexController
{
    /**
     * The flat page list the docs search box indexes in the browser, cached until a page file changes. `$collection` comes from the route's defaults.
     */
    public function __invoke(string $collection, DocsRegistry $docs, MarkdownRenderer $renderer): JsonResponse
    {
        $currentCollection = $docs->findOrFail($collection);

        $key = "docs.search-index.{$collection}." . hash('sha256', $currentCollection->fingerprint() . config('app.url'));

        $entries = Cache::remember($key, now()->addDay(), fn(): array => $currentCollection->pages()
            ->flatMap(fn(DocsPage $page): array => $this->sections($page, $currentCollection->pageUrl($page), $renderer->render($page->body)->html))
            ->values()
            ->all());

        return response()->json($entries)->setPrivate()->setMaxAge(300);
    }

    /**
     * One entry per page intro and per `##` / `###` heading, so a hit can link to the part of the page that matched.
     * A `###` entry also carries the `##` it sits under.
     *
     * @return list<array{id: string, section: string, page: string, heading: string|null, subheading: string|null, text: string, url: string}>
     */
    private function sections(DocsPage $page, string $url, string $html): array
    {
        $parts = preg_split('/<h([23]) id="([^"]+)">(.*?)<\/h[23]>/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];

        $entries = [$this->entry($page, $url, null, null, null, $parts[0])];
        $heading = null;

        for ($i = 1; $i < count($parts); $i += 4) {
            $title = $this->plainText($parts[$i + 2]);

            if ($parts[$i] === '2') {
                $heading = $title;
            }

            $entries[] = $this->entry($page, $url, $parts[$i + 1], $parts[$i] === '2' ? $title : $heading, $parts[$i] === '3' ? $title : null, $parts[$i + 3] ?? '');
        }

        return array_values(array_filter($entries, fn(array $entry): bool => $entry['heading'] !== null || $entry['text'] !== ''));
    }

    /**
     * @return array{id: string, section: string, page: string, heading: string|null, subheading: string|null, text: string, url: string}
     */
    private function entry(DocsPage $page, string $url, ?string $anchor, ?string $heading, ?string $subheading, string $html): array
    {
        return [
            'id'         => $page->slug . ($anchor === null ? '' : "#{$anchor}"),
            'section'    => $page->section,
            'page'       => $page->title,
            'heading'    => $heading,
            'subheading' => $subheading,
            'text'       => $this->plainText($html),
            'url'        => $anchor === null ? $url : "{$url}#{$anchor}",
        ];
    }

    private function plainText(string $html): string
    {
        $withoutAnchors = (string) preg_replace('/<a[^>]*class="docs-anchor"[^>]*>.*?<\/a>/s', '', $html);

        $spaced = (string) preg_replace('/<\/(p|li|td|th|tr|div|h[1-6]|pre|blockquote)>/', '$0 ', $withoutAnchors);

        return trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($spaced))));
    }
}
