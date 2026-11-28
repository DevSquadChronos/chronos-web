<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Docs;

use App\Services\ApiDocs\ApiDocumentation;
use Illuminate\Http\Response;

class SitemapController
{
    public function __invoke(ApiDocumentation $docs): Response
    {
        $urls = $docs->pages()
            ->map(fn($page): string => '<url><loc>' . e(route('docs.api.show', $page->slug)) . '</loc></url>')
            ->implode('');

        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . $urls . '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
