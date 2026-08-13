<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;

class HomeController
{
    public function __invoke(): RedirectResponse
    {
        $organization = auth()->user()->currentOrganization;

        if ($organization === null) {
            return to_route('onboarding.organization.create');
        }

        return to_route('dashboard', ['organization' => $organization->slug]);
    }
}
