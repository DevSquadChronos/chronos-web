<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Docs;

use App\Services\ApiDocs\ApiDocumentation;
use Illuminate\Http\Response;

/**
 * Serves a docs page as plain markdown so AI models and scripts can read it without running the SPA.
 */
class ApiDocsMarkdownController
{
    public function __invoke(string $page, ApiDocumentation $docs): Response
    {
        $current = $docs->find($page);

        abort_if($current === null, 404);

        $header = "# {$current->title}\n\n";

        if ($current->description !== null) {
            $header .= "> {$current->description}\n\n";
        }

        $body = str_replace('](/images/', '](' . url('/images') . '/', $current->body);

        return response($header . $body, 200, ['Content-Type' => 'text/markdown; charset=UTF-8']);
    }
}
