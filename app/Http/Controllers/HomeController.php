<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Auth\RedirectMemberWithoutActiveOrganization;
use App\Actions\Dashboard\ResolvePermittedDashboard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HomeController
{
    public function __invoke(Request $request, ResolvePermittedDashboard $resolvePermittedDashboard, RedirectMemberWithoutActiveOrganization $redirectMemberWithoutActiveOrganization): RedirectResponse
    {
        $user         = $request->user();
        $organization = $user->currentOrganization;

        if ($organization === null || !$user->isMemberOf($organization)) {
            $organization = $user->firstActiveOrganization();
        }

        if ($organization === null && $user->hasDeactivatedMembership()) {
            return $redirectMemberWithoutActiveOrganization->handle($request);
        }

        if ($organization === null) {
            return to_route('onboarding.organization.create');
        }

        return redirect($resolvePermittedDashboard->handle($organization, $user));
    }
}
