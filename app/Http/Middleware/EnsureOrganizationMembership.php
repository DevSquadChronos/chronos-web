<?php

declare(strict_types = 1);

namespace App\Http\Middleware;

use App\Actions\Auth\RedirectMemberWithoutActiveOrganization;
use App\Models\Organization;
use App\Models\OrganizationUser;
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

        $membership = OrganizationUser::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->first(['id', 'deactivated_at']);

        if ($membership?->isDeactivated()) {
            return $this->sendDeactivatedMemberAway($request);
        }

        abort_unless($membership instanceof OrganizationUser, Response::HTTP_NOT_FOUND);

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
