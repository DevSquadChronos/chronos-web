<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Docs;

use App\Services\ApiDocs\ApiDocumentation;
use App\Services\ApiDocs\MarkdownRenderer;
use Inertia\Inertia;
use Inertia\Response;

class ApiDocsPageController
{
    public function __invoke(string $page, ApiDocumentation $docs, MarkdownRenderer $renderer): Response
    {
        $current = $docs->find($page);

        abort_if($current === null, 404);

        $rendered   = $renderer->render($current->body);
        $neighbours = $docs->neighbours($current);

        return Inertia::render('docs/api/show', [
            'page' => [
                'slug'        => $current->slug,
                'title'       => $current->title,
                'section'     => $current->section,
                'description' => $current->description,
                'html'        => $rendered->html,
                'markdownUrl' => route('docs.api.markdown', $current->slug),
            ],
            'headings'   => $rendered->headings,
            'navigation' => $docs->navigation(),
            'previous'   => $neighbours['previous'],
            'next'       => $neighbours['next'],
        ]);
    }
}
