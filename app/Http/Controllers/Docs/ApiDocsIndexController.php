<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Docs;

use App\Services\ApiDocs\ApiDocumentation;
use Illuminate\Http\RedirectResponse;

class ApiDocsIndexController
{
    public function __invoke(ApiDocumentation $docs): RedirectResponse
    {
        $first = $docs->pages()->first();

        abort_if($first === null, 404);

        return to_route('docs.api.show', $first->slug);
    }
}
