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

        session()->put("dashboard.get-started-dismissed.{$organization->id}", true);

        return back();
    }
}
