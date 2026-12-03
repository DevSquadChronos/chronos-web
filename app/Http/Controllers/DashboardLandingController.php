<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Dashboard\ResolvePermittedDashboard;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DashboardLandingController
{
    public function __invoke(Request $request, ResolvePermittedDashboard $resolvePermittedDashboard): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = $request->user();

        return redirect($resolvePermittedDashboard->handle($organization, $user));
    }
}
