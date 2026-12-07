<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\Organizations\UpdateOrganizationCreationAvailability;
use App\Http\Requests\Settings\OrganizationCreationUpdateRequest;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class OrganizationCreationController
{
    public function __invoke(
        OrganizationCreationUpdateRequest $request,
        UpdateOrganizationCreationAvailability $updateAvailability,
    ): RedirectResponse {
        /** @var Organization $organization */
        $organization = tenant();

        $updateAvailability->handle($request->boolean('allow_organization_creation'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Organization creation updated.')]);

        return to_route('organization.edit', ['organization' => $organization->slug]);
    }
}
