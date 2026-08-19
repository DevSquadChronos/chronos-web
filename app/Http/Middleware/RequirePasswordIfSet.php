<?php

declare(strict_types = 1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePasswordIfSet
{
    public function __construct(private RequirePassword $requirePassword) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->password === null) {
            return $next($request);
        }

        return $this->requirePassword->handle($request, $next);
    }
}
