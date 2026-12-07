<?php

declare(strict_types = 1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * After signing in, Inertia follows the redirect back to the OAuth consent page
 * over XHR. The page may answer with a redirect to the AI assistant's site,
 * which XHR cannot follow across origins, so the browser loads it in full.
 */
class EnsureFullPageVisit
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasHeader('X-Inertia')) {
            return Inertia::location($request->fullUrl());
        }

        return $next($request);
    }
}
