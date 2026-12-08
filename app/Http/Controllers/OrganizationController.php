<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Organizations\CreateOrganization;
use App\Http\Requests\OrganizationStoreRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Throwable;

class OrganizationController
{
    public function __invoke(OrganizationStoreRequest $request, CreateOrganization $createOrganization): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $organization = $createOrganization->handle($request->validated(), $user);
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['name' => __('We could not create your organization. Please try again.')]);
        }

        return redirect($organization->dashboardUrl());
    }
}
