<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Models\Organization;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;

class SwitchOrganizationController
{
    use AuthorizesRequests;

    public function store(Organization $organization): RedirectResponse
    {
        $this->authorize('view', $organization);

        auth()->user()->update(['current_organization_id' => $organization->id]);

        return to_route('dashboard');
    }
}
