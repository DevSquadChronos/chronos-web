<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\Monitoring\ResolveMonitoringSettings;
use App\Enums\IdleReminder;
use App\Enums\ScreenshotInterval;
use App\Http\Requests\Settings\MonitoringUpdateRequest;
use App\Http\Resources\MonitoringSettingsResource;
use App\Models\MonitoringSetting;
use App\Models\Organization;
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

        $this->authorize('updateMonitoring', $organization);

        $settings = $organization->run(fn() => $resolveMonitoringSettings->handle());

        return Inertia::render('organization-settings/monitoring', [
            'settings'                  => new MonitoringSettingsResource($settings)->resolve(),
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
}
