<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdateMemberMonitoringRequest;
use App\Models\MonitoringSetting;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class MemberMonitoringController
{
    public function update(UpdateMemberMonitoringRequest $request, User $user): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        OrganizationUser::query()->forMember($organization, $user)->firstOrFail();

        $organization->run(fn() => MonitoringSetting::storeForUser($user, $request->validated()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Member monitoring settings updated.')]);

        return back();
    }
}
