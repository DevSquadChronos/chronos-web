<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\ExternalApi\GenerateApiKey;
use App\Actions\ExternalApi\RegenerateApiKey;
use App\Models\Organization;
use App\Models\OrganizationApiKey;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ExternalApiIntegrationController
{
    use AuthorizesRequests;

    public function store(Request $request, GenerateApiKey $generateApiKey): RedirectResponse
    {
        $this->authorizeOrganization();
        abort_if($request->session()->has('impersonate'), 403);

        /** @var User $user */
        $user = $request->user();
        $key  = $generateApiKey->handle($user);

        if ($key === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('An API key already exists.')]);

            return back();
        }

        Inertia::flash('externalApiKey', $key);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('API key generated')]);

        return back();
    }

    public function update(Request $request, RegenerateApiKey $regenerateApiKey): RedirectResponse
    {
        $this->authorizeOrganization();
        abort_if($request->session()->has('impersonate'), 403);

        /** @var User $user */
        $user = $request->user();
        $key  = $regenerateApiKey->handle(OrganizationApiKey::query()->firstOrFail(), $user);

        Inertia::flash('externalApiKey', $key);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('API key regenerated')]);

        return back();
    }

    public function destroy(): RedirectResponse
    {
        $this->authorizeOrganization();

        OrganizationApiKey::query()->firstOrFail()->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('API key invalidated')]);

        return back();
    }

    private function authorizeOrganization(): void
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('manageIntegrations', $organization);
    }
}
