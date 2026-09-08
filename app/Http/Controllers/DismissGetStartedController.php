<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Models\Organization;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;

class DismissGetStartedController
{
    use AuthorizesRequests;

    public function __invoke(): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('dismissGetStarted', $organization);

        $organization->dashboard_get_started_dismissed = true;
        $organization->save();

        return back();
    }
}
