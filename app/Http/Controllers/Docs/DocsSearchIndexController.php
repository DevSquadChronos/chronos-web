<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Docs;

use App\Services\Docs\DocsRegistry;
use App\Services\Docs\DocsSearchIndex;
use Illuminate\Http\JsonResponse;

class DocsSearchIndexController
{
    /**
     * `$collection` comes from the route's defaults.
     */
    public function __invoke(string $collection, DocsRegistry $docs, DocsSearchIndex $searchIndex): JsonResponse
    {
        return response()->json($searchIndex->entries($docs->findOrFail($collection)))->setPrivate()->setMaxAge(300);
    }
}
