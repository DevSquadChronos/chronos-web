<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Docs;

use App\DTO\ApiDocs\DocsPage;
use App\Services\ApiDocs\ApiDocumentation;
use Illuminate\Http\Response;

/**
 * Serves /llms.txt, the llmstxt.org index that points AI models at the markdown version of each docs page.
 */
class LlmsTxtController
{
    public function __invoke(ApiDocumentation $docs): Response
    {
        $name = config('app.name');

        $lines = ["# {$name} API documentation", '', "> Reference and guides for the {$name} external API. Every page below is available as plain markdown.", ''];

        foreach ($docs->pages()->groupBy('sectionPosition') as $pages) {
            $lines[] = '## ' . $pages->first()->section;
            $lines[] = '';

            foreach ($pages as $page) {
                /** @var DocsPage $page */
                $line = "- [{$page->title}](" . route('docs.api.markdown', $page->slug) . ')';

                $lines[] = $page->description === null ? $line : "{$line}: {$page->description}";
            }

            $lines[] = '';
        }

        return response(implode("\n", $lines), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
