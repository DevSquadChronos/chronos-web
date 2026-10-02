<?php

declare(strict_types = 1);

namespace App\Http\Middleware;

use App\Models\Organization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Initializes tenancy for the organization bound from the `{organization:slug}`
 * route parameter, so the desktop API reads and writes are scoped to it.
 */
class InitializeTenancyFromRouteOrganization
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $organization = $request->route('organization');

        if ($organization instanceof Organization) {
            tenancy()->initialize($organization);
        }

        return $next($request);
    }
}
