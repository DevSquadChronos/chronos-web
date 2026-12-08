<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Http\Requests\Settings\OrganizationPtoRequestsUpdateRequest;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class OrganizationPtoRequestsController
{
    public function update(OrganizationPtoRequestsUpdateRequest $request): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $organization->pto_requests_enabled = $request->boolean('pto_requests_enabled');

        if ($request->has('time_off_allowance_hours')) {
            $organization->time_off_allowance_hours = $request->validated('time_off_allowance_hours');
        }

        $organization->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Time off requests updated.')]);

        return to_route('organization.edit', ['organization' => $organization->slug]);
    }
}
