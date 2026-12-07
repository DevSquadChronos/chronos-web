<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Docs;

use App\Services\Docs\DocsRegistry;
use Illuminate\Http\Response;

/**
 * Serves a docs page as plain markdown so AI models and scripts can read it without running the SPA.
 */
class DocsMarkdownController
{
    /**
     * `$collection` comes from the route's defaults, which Laravel appends after the URI parameters.
     */
    public function __invoke(string $page, string $collection, DocsRegistry $docs): Response
    {
        $current = $docs->findOrFail($collection)->findOrFail($page);

        $header = "# {$current->title}\n\n";

        if ($current->description !== null) {
            $header .= "> {$current->description}\n\n";
        }

        $body = str_replace('](/images/', '](' . url('/images') . '/', $current->body);

        return response($header . $body, 200, ['Content-Type' => 'text/markdown; charset=UTF-8']);
    }
}
