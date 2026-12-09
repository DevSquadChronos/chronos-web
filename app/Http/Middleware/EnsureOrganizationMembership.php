<?php

declare(strict_types = 1);

namespace App\Http\Middleware;

use App\Actions\Auth\RedirectMemberWithoutActiveOrganization;
use App\Models\Organization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOrganizationMembership
{
    public function __construct(private readonly RedirectMemberWithoutActiveOrganization $redirectMemberWithoutActiveOrganization) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        $user = $request->user();

        if ($user->isDeactivatedIn($organization)) {
            return $this->sendDeactivatedMemberAway($request);
        }

        abort_unless(
            $user->can('view', $organization),
            404
        );

        if ($user->current_organization_id !== $organization->id) {
            $user->update(['current_organization_id' => $organization->id]);
        }

        return $next($request);
    }

    private function sendDeactivatedMemberAway(Request $request): Response
    {
        $fallback = $request->user()->firstActiveOrganization();

        if ($fallback instanceof Organization) {
            return redirect($fallback->dashboardUrl());
        }

        return $this->redirectMemberWithoutActiveOrganization->handle($request);
    }
}
