<?php

declare(strict_types = 1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accounts created through Google sign-in have no password to confirm, so
 * the confirmation step only applies to accounts that do have one.
 */
class RequirePasswordWhenSet
{
    public function __construct(private readonly RequirePassword $requirePassword) {}

    public function handle(Request $request, Closure $next, ?string $redirectToRoute = null, string | int | null $passwordTimeoutSeconds = null): Response
    {
        abort_if($request->session()->has('impersonate'), 403);

        if ($request->user()?->password === null) {
            return $next($request);
        }

        return $this->requirePassword->handle($request, $next, $redirectToRoute, $passwordTimeoutSeconds);
    }
}
