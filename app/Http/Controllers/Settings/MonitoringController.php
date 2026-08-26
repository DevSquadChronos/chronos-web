<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\Monitoring\ResolveMonitoringSettings;
use App\Enums\IdleReminder;
use App\Enums\ScreenshotInterval;
use App\Http\Requests\Settings\MonitoringIndexRequest;
use App\Http\Requests\Settings\MonitoringMemberUpdateRequest;
use App\Http\Requests\Settings\MonitoringRoleUpdateRequest;
use App\Http\Requests\Settings\MonitoringUpdateRequest;
use App\Http\Resources\MonitoringMemberResource;
use App\Http\Resources\MonitoringSettingsResource;
use App\Http\Resources\RoleMonitoringResource;
use App\Models\MonitoringSetting;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class MonitoringController
{
    use AuthorizesRequests;

    private const int MEMBERS_PER_PAGE = 10;

    public function edit(MonitoringIndexRequest $request, ResolveMonitoringSettings $resolveMonitoringSettings): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('updateMonitoring', $organization);

        $membersFilters = $request->membersFilters();

        $memberPage = $organization->users()
            ->search($membersFilters['search'])
            ->orderBy('name')
            ->paginate(self::MEMBERS_PER_PAGE, ['*'], 'membersPage')
            ->onEachSide(1)
            ->withQueryString();

        [$settings, $roles, $members] = $organization->run(function () use ($resolveMonitoringSettings, $memberPage) {
            $roleModels  = Role::query()->orderBy('id')->get();
            $rolesBySlug = $roleModels->keyBy('slug');

            return [
                $resolveMonitoringSettings->handle(),
                RoleMonitoringResource::collection($roleModels)->resolve(),
                $memberPage->through(function (User $member) use ($rolesBySlug) {
                    /** @var OrganizationUser $membership */
                    $membership = $member->pivot;

                    return new MonitoringMemberResource($member, $rolesBySlug->get($membership->role))->resolve();
                }),
            ];
        });

        return Inertia::render('organization-settings/monitoring', [
            'settings'                  => new MonitoringSettingsResource($settings)->resolve(),
            'roles'                     => $roles,
            'members'                   => $members,
            'membersFilters'            => $membersFilters,
            'section'                   => $request->section()->value,
            'screenshotIntervalOptions' => array_map(
                fn(ScreenshotInterval $interval) => ['value' => $interval->value, 'label' => $interval->label()],
                ScreenshotInterval::cases(),
            ),
            'idleReminderOptions' => array_map(
                fn(IdleReminder $idleReminder) => ['value' => $idleReminder->value, 'label' => $idleReminder->label()],
                IdleReminder::cases(),
            ),
        ]);
    }

    public function update(MonitoringUpdateRequest $request): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $organization->run(fn() => MonitoringSetting::storeForOrganization($request->validated()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Monitoring settings updated.')]);

        return to_route('monitoring.edit', ['organization' => $organization->slug]);
    }

    public function updateRole(MonitoringRoleUpdateRequest $request, Role $role): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $organization->run(fn() => MonitoringSetting::storeForRole($role, $request->validated()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role monitoring settings updated.')]);

        return back();
    }

    public function updateMember(MonitoringMemberUpdateRequest $request, User $user): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        OrganizationUser::query()->forMember($organization, $user)->firstOrFail();

        $organization->run(fn() => MonitoringSetting::storeForUser($user, $request->validated()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Member monitoring settings updated.')]);

        return back();
    }

    public function destroyRole(Role $role): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('updateMonitoring', $organization);

        $organization->run(fn() => MonitoringSetting::storeForRole($role, MonitoringSetting::clearedValues()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role monitoring overrides cleared.')]);

        return back();
    }

    public function destroyMember(User $user): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('updateMonitoring', $organization);

        OrganizationUser::query()->forMember($organization, $user)->firstOrFail();

        $organization->run(fn() => MonitoringSetting::storeForUser($user, MonitoringSetting::clearedValues()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Member monitoring overrides cleared.')]);

        return back();
    }
}
