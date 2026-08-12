<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Http\Requests\Settings\OrganizationUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationController
{
    /**
     * Show the organization settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/organization', [
            'organization' => $request->user()->currentOrganization,
        ]);
    }

    /**
     * Update the current organization's name.
     */
    public function update(OrganizationUpdateRequest $request): RedirectResponse
    {
        $request->user()->currentOrganization->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Organization updated.')]);

        return to_route('organization.edit');
    }
}
