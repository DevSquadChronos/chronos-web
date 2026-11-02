<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\Sparta\ConnectSparta;
use App\Actions\Sparta\RegenerateSpartaKey;
use App\Models\Organization;
use App\Models\SpartaConnection;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SpartaIntegrationController
{
    use AuthorizesRequests;

    public function store(Request $request, ConnectSparta $connectSparta): RedirectResponse
    {
        $this->authorizeOrganization();

        /** @var User $user */
        $user = $request->user();
        $key  = $connectSparta->handle($user);

        if ($key === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Sparta is already connected.')]);

            return back();
        }

        Inertia::flash('spartaApiKey', $key);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Sparta key generated')]);

        return back();
    }

    public function update(Request $request, RegenerateSpartaKey $regenerateSpartaKey): RedirectResponse
    {
        $this->authorizeOrganization();

        /** @var User $user */
        $user = $request->user();
        $key  = $regenerateSpartaKey->handle(SpartaConnection::query()->firstOrFail(), $user);

        Inertia::flash('spartaApiKey', $key);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Sparta key regenerated')]);

        return back();
    }

    public function destroy(): RedirectResponse
    {
        $this->authorizeOrganization();

        SpartaConnection::query()->firstOrFail()->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Sparta key invalidated')]);

        return back();
    }

    private function authorizeOrganization(): void
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('manageIntegrations', $organization);
    }
}
