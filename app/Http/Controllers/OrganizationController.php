<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Http\Requests\OrganizationStoreRequest;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class OrganizationController
{
    public function __invoke(OrganizationStoreRequest $request): RedirectResponse
    {
        $user         = $request->user();
        $organization = null;

        try {
            DB::transaction(function () use ($request, $user, &$organization) {
                $organization = Organization::create($request->validated());

                $organization->addOwner($user);
            });
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['name' => 'We could not create your organization. Please try again.']);
        }

        return to_route('dashboard', ['organization' => $organization->slug]);
    }
}
