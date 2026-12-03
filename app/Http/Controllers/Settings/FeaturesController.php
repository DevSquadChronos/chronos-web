<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Features\ProductManagerReportingLine;
use App\Http\Requests\Settings\UpdateOrganizationFeaturesRequest;
use App\Models\Organization;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Pennant\Feature;

class FeaturesController
{
    use AuthorizesRequests;

    public function edit(): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('manageFeatures', $organization);

        return Inertia::render('organization-settings/features', [
            'features' => [
                'productManagerReportingLine' => Feature::for($organization)->active(ProductManagerReportingLine::class),
            ],
        ]);
    }

    public function update(UpdateOrganizationFeaturesRequest $request): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $validated = $request->validated();

        if ($validated['product_manager_reporting_line']) {
            Feature::for($organization)->activate(ProductManagerReportingLine::class);
        } else {
            Feature::for($organization)->deactivate(ProductManagerReportingLine::class);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Feature settings updated.')]);

        return to_route('features.edit', ['organization' => $organization->slug]);
    }
}
