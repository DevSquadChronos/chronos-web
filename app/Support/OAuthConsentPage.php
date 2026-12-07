<?php

declare(strict_types = 1);

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Passport\Client;
use Symfony\Component\HttpFoundation\Response;

/**
 * The page where a person lets an AI assistant connect to Chronos, and the
 * same page with a plain message when the connection cannot go ahead.
 */
class OAuthConsentPage
{
    public static function consent(Request $request, Client $client, User $user, string $authToken): Response
    {
        $redirectUri = (string) ($request->query('redirect_uri') ?: ($client->redirect_uris[0] ?? ''));

        return Inertia::render('auth/oauth-authorize', [
            'clientName' => $client->name,
            'returnTo'   => self::returnTo($redirectUri),
            'email'      => $user->email,
            'authToken'  => $authToken,
            'csrfToken'  => csrf_token(),
            'error'      => null,
        ])->toResponse($request);
    }

    public static function error(Request $request, string $error, int $status): Response
    {
        return Inertia::render('auth/oauth-authorize', [
            'clientName' => null,
            'returnTo'   => null,
            'email'      => null,
            'authToken'  => null,
            'csrfToken'  => null,
            'error'      => $error,
        ])->toResponse($request)->setStatusCode($status);
    }

    /**
     * Where the code goes, in words a person can check: the website's host,
     * or an app on their computer for loopback and custom-scheme callbacks.
     */
    private static function returnTo(string $redirectUri): ?string
    {
        $scheme = parse_url($redirectUri, PHP_URL_SCHEME);
        $host   = parse_url($redirectUri, PHP_URL_HOST);

        return match (true) {
            !is_string($scheme) || !is_string($host)                   => null,
            !in_array($scheme, ['http', 'https'], true)                => (string) __('an app on this computer'),
            in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) => (string) __('an app on this computer'),
            default                                                    => $host,
        };
    }
}
