<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\Organizations\TransferOrganizationOwnership;
use App\Http\Requests\Settings\TransferOrganizationOwnershipRequest;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class OrganizationOwnershipController
{
    public function update(TransferOrganizationOwnershipRequest $request, TransferOrganizationOwnership $transferOwnership): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $currentOwner */
        $currentOwner = $request->user();

        $newOwner = User::query()->findOrFail($request->integer('user_id'));

        $transferOwnership->handle($organization, $currentOwner, $newOwner);

        Inertia::flash('toast', [
            'type'    => 'success',
            'message' => __('Ownership transferred to :name.', ['name' => $newOwner->name]),
        ]);

        return redirect($organization->dashboardUrl());
    }
}
