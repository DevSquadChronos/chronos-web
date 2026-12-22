<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Docs;

use App\DTO\Docs\DocsPage;
use App\Services\Docs\DocsCollection;
use App\Services\Docs\DocsRegistry;
use Illuminate\Http\Response;

class SitemapController
{
    public function __invoke(DocsRegistry $docs): Response
    {
        $landing = config('landing.enabled') ? '<url><loc>' . e(route('welcome')) . '</loc></url>' : '';

        $urls = $landing . $docs->collections()
            ->flatMap(fn(DocsCollection $collection): array => $collection->pages()
                ->map(fn(DocsPage $page): string => '<url><loc>' . e($collection->pageUrl($page)) . '</loc></url>')
                ->all())
            ->implode('');

        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . $urls . '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
