<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Http\Requests\Settings\OrganizationTimezoneUpdateRequest;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class OrganizationTimezoneController
{
    public function update(OrganizationTimezoneUpdateRequest $request): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $organization->update(['timezone' => $request->validated('timezone')]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Time zone updated.')]);

        return to_route('organization.edit', ['organization' => $organization->slug]);
    }
}
