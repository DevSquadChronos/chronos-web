<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HomeController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user         = $request->user();
        $organization = $user->currentOrganization;

        if ($organization === null || !$user->isMemberOf($organization)) {
            $organization = $user->firstActiveOrganization();
        }

        if ($organization === null) {
            return to_route('onboarding.organization.create');
        }

        return redirect($organization->dashboardUrl());
    }
}
