<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Docs;

use App\Services\Docs\DocsRegistry;
use Illuminate\Http\RedirectResponse;

class DocsIndexController
{
    public function __invoke(string $collection, DocsRegistry $docs): RedirectResponse
    {
        $current = $docs->findOrFail($collection);

        return redirect($current->pageUrl($current->firstOrFail()));
    }
}
