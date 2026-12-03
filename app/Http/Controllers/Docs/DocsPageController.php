<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Docs;

use App\Services\Docs\DocsRegistry;
use App\Services\Docs\MarkdownRenderer;
use Inertia\Inertia;
use Inertia\Response;

class DocsPageController
{
    /**
     * `$collection` comes from the route's defaults, which Laravel appends after the URI parameters.
     */
    public function __invoke(string $page, string $collection, DocsRegistry $docs, MarkdownRenderer $renderer): Response
    {
        $currentCollection = $docs->findOrFail($collection);
        $current           = $currentCollection->findOrFail($page);

        $rendered   = $renderer->render($current->body);
        $neighbours = $currentCollection->neighbours($current);

        return Inertia::render('docs/show', [
            'collection' => [
                'key'   => $currentCollection->key,
                'title' => $currentCollection->title,
                'url'   => $currentCollection->url(),
            ],
            'collections' => $docs->links(),
            'page'        => [
                'slug'        => $current->slug,
                'title'       => $current->title,
                'section'     => $current->section,
                'description' => $current->description,
                'html'        => $rendered->html,
                'markdownUrl' => $currentCollection->markdownUrl($current),
            ],
            'headings'   => $rendered->headings,
            'navigation' => $currentCollection->navigation(),
            'previous'   => $neighbours['previous'],
            'next'       => $neighbours['next'],
        ]);
    }
}
