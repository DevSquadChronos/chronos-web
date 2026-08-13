<?php

declare(strict_types = 1);

namespace App\Http\Middleware;

use App\Models\Organization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOrganizationMembership
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        $user = $request->user();

        abort_unless(
            $user->organizations()->where('organizations.id', $organization->id)->exists(),
            403
        );

        if ($user->current_organization_id !== $organization->id) {
            $user->update(['current_organization_id' => $organization->id]);
        }

        return $next($request);
    }
}
