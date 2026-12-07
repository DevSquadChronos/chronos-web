<?php

declare(strict_types = 1);

namespace App\Http\Middleware;

use App\Support\OAuthConsentPage;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Like the desktop sign-in, an impersonation session must never connect an AI
 * assistant: the connection would outlive the session it came from by weeks.
 */
class EnsureNotImpersonating
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->session()->has('impersonate')) {
            return $next($request);
        }

        return OAuthConsentPage::error($request, 'impersonating', 403);
    }
}
