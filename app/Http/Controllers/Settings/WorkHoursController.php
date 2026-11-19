<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Http\Requests\Settings\WorkHoursUpdateRequest;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class WorkHoursController
{
    use AuthorizesRequests;

    public function edit(): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('viewCompanyInsights', $organization);

        $roles = Role::query()->pluck('name', 'id');

        return Inertia::render('organization-settings/work-hours', [
            'expectedWeeklyHours' => $organization->expectedWeeklyHours(),
            'members'             => $organization->users()
                ->wherePivotNull('deactivated_at')
                ->orderBy('name')
                ->get(['users.id', 'users.name', 'users.avatar'])
                ->map(function (User $member) use ($roles): array {
                    /** @var OrganizationUser $membership */
                    $membership = $member->pivot;

                    return [
                        'userId'              => $member->id,
                        'name'                => $member->name,
                        'avatar'              => $member->avatar,
                        'role'                => (string) $roles->get($membership->role_id, ''),
                        'expectedWeeklyHours' => $membership->expected_weekly_hours !== null ? (float) $membership->expected_weekly_hours : null,
                    ];
                })
                ->all(),
        ]);
    }

    public function update(WorkHoursUpdateRequest $request): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $organization->update(['expected_weekly_hours' => $request->expectedWeeklyHours()]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Expected hours updated.')]);

        return back();
    }

    public function updateMember(WorkHoursUpdateRequest $request, User $user): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        OrganizationUser::query()->forMember($organization, $user)->firstOrFail()
            ->update(['expected_weekly_hours' => $request->expectedWeeklyHours()]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Member expected hours updated.')]);

        return back();
    }

    public function destroyMember(User $user): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('viewCompanyInsights', $organization);

        OrganizationUser::query()->forMember($organization, $user)->firstOrFail()
            ->update(['expected_weekly_hours' => null]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Member now uses the workspace default.')]);

        return back();
    }
}
