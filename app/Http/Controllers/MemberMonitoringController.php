<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdateMemberMonitoringRequest;
use App\Models\MonitoringSetting;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class MemberMonitoringController
{
    use AuthorizesRequests;

    public function update(UpdateMemberMonitoringRequest $request, User $user): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        OrganizationUser::query()->forMember($organization, $user)->firstOrFail();

        $organization->run(fn() => MonitoringSetting::storeForUser($user, $request->validated()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Member monitoring settings updated.')]);

        return back();
    }

    public function destroy(User $user): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('update', $organization);

        OrganizationUser::query()->forMember($organization, $user)->firstOrFail();

        $organization->run(fn() => MonitoringSetting::storeForUser($user, MonitoringSetting::clearedValues()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Member monitoring overrides cleared.')]);

        return back();
    }
}
