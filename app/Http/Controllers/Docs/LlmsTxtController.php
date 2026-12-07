<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Docs;

use App\DTO\Docs\DocsPage;
use App\Services\Docs\DocsRegistry;
use Illuminate\Http\Response;

/**
 * Serves /llms.txt, the llmstxt.org index that points AI models at the markdown version of each docs page.
 */
class LlmsTxtController
{
    public function __invoke(DocsRegistry $docs): Response
    {
        $name = config('app.name');

        $lines = ["# {$name} documentation", '', "> Guides and reference for {$name}. Every page below is available as plain markdown.", ''];

        foreach ($docs->collections() as $collection) {
            $line = "- [{$collection->title}](" . $collection->url() . ')';

            $lines[] = $collection->description === null ? $line : "{$line}: {$collection->description}";
        }

        $lines[] = '';

        foreach ($docs->collections() as $collection) {
            foreach ($collection->pages()->groupBy('sectionPosition') as $pages) {
                $lines[] = "## {$collection->title}: " . $pages->first()->section;
                $lines[] = '';

                foreach ($pages as $page) {
                    /** @var DocsPage $page */
                    $line = "- [{$page->title}](" . $collection->markdownUrl($page) . ')';

                    $lines[] = $page->description === null ? $line : "{$line}: {$page->description}";
                }

                $lines[] = '';
            }
        }

        return response(implode("\n", $lines), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
