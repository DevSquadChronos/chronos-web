<?php

declare(strict_types = 1);

namespace App\Http\Middleware;

use App\Support\OAuthConsentPage;
use Closure;
use Illuminate\Http\Request;
use Laravel\Passport\Client;
use Symfony\Component\HttpFoundation\Response;

/**
 * Assistants register themselves, so Chronos cannot vouch for any of them:
 * the person approves every connection, even one they approved before, and
 * the code is bound to the assistant with S256 PKCE only, and prompt=none is
 * refused because it asks to skip that approval. Passport would otherwise
 * approve silently, accept plain PKCE, and sign the person out on
 * prompt=login. An assistant whose client was pruned is asked to be added
 * again. A request Passport refuses without sending the person back to the
 * assistant shows a message instead of the raw OAuth error.
 */
class EnsureStrictOAuthAuthorization
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->query('code_challenge_method') !== 'S256') {
            return OAuthConsentPage::error($request, 'invalid_request', 400);
        }

        if (in_array('none', explode(' ', (string) $request->query('prompt')), true)) {
            return OAuthConsentPage::error($request, 'consent_required', 400);
        }

        if ($request->filled('client_id') && !Client::query()->whereKey((string) $request->query('client_id'))->exists()) {
            return OAuthConsentPage::error($request, 'unknown_client', 400);
        }

        $request->query->set('prompt', 'consent');

        $response = $next($request);

        return $response->isClientError()
            ? OAuthConsentPage::error($request, 'invalid_request', 400)
            : $response;
    }
}
