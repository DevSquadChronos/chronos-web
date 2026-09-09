<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\Monitoring\ResolveMonitoringSettings;
use App\Http\Resources\Api\MonitoringSettingsResource;
use App\Models\Organization;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MonitoringSettingsController
{
    use AuthorizesRequests;

    public function __invoke(Request $request, Organization $organization, ResolveMonitoringSettings $resolveMonitoringSettings): JsonResponse
    {
        $this->authorize('view', $organization);

        $role = $request->user()->organizationRole($organization);

        $settings = $organization->run(
            fn() => $resolveMonitoringSettings->handle($role, $request->user())
        );

        return response()->json([
            'monitoringSettings' => new MonitoringSettingsResource($settings),
        ]);
    }
}
