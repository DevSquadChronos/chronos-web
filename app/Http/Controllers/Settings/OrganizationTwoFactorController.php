<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\Organizations\UpdateOrganizationTwoFactorRequirement;
use App\Http\Requests\Settings\OrganizationTwoFactorUpdateRequest;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class OrganizationTwoFactorController
{
    public function update(
        OrganizationTwoFactorUpdateRequest $request,
        UpdateOrganizationTwoFactorRequirement $updateRequirement,
    ): RedirectResponse {
        /** @var Organization $organization */
        $organization = tenant();

        $updateRequirement->handle($organization, $request->boolean('require_two_factor'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Two-factor requirement updated.')]);

        return to_route('organization.edit', ['organization' => $organization->slug]);
    }
}
