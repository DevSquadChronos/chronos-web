<?php

declare(strict_types = 1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOrganizationSelected
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->current_organization_id === null) {
            return redirect()->route('onboarding.organization.create');
        }

        return $next($request);
    }
}
