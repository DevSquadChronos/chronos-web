<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\Monitoring\ResolveMonitoringSettings;
use App\Enums\IdleReminder;
use App\Enums\ScreenshotInterval;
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

    public function edit(ResolveMonitoringSettings $resolveMonitoringSettings): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('update', $organization);

        $memberships = OrganizationUser::query()
            ->where('organization_id', $organization->id)
            ->get()
            ->keyBy('user_id');

        $memberUsers = User::query()
            ->whereIn('id', $memberships->keys())
            ->orderBy('name')
            ->get();

        [$settings, $roles, $members] = $organization->run(function () use ($resolveMonitoringSettings, $memberships, $memberUsers) {
            $roleModels  = Role::query()->orderBy('id')->get();
            $rolesBySlug = $roleModels->keyBy('slug');

            return [
                $resolveMonitoringSettings->handle(),
                RoleMonitoringResource::collection($roleModels)->resolve(),
                $memberUsers
                    ->map(function (User $member) use ($memberships, $rolesBySlug) {
                        /** @var OrganizationUser $membership */
                        $membership = $memberships->get($member->id);

                        return new MonitoringMemberResource($member, $rolesBySlug->get($membership->role))->resolve();
                    })
                    ->values()
                    ->all(),
            ];
        });

        return Inertia::render('organization-settings/monitoring', [
            'settings'                  => new MonitoringSettingsResource($settings)->resolve(),
            'roles'                     => $roles,
            'members'                   => $members,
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

        return to_route('monitoring.edit', ['organization' => $organization->slug]);
    }

    public function destroyRole(Role $role): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('update', $organization);

        $organization->run(fn() => MonitoringSetting::storeForRole($role, MonitoringSetting::clearedValues()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role monitoring overrides cleared.')]);

        return to_route('monitoring.edit', ['organization' => $organization->slug]);
    }
}
