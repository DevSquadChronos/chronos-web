<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Dashboard\ListNotReportingDevices;
use App\Actions\Dashboard\ResolveCompanyDashboardQuery;
use App\Http\Requests\Dashboard\CompanyDashboardRequest;
use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class CompanyDashboardAgentCoverageDevicesController
{
    public function __invoke(
        CompanyDashboardRequest $request,
        ResolveCompanyDashboardQuery $resolveQuery,
        ListNotReportingDevices $listDevices,
    ): JsonResponse {
        Gate::authorize('viewAny', SuspiciousActivityEvent::class);

        /** @var Organization $organization */
        $organization = tenant();

        $query = $resolveQuery->handle($organization, $request);

        return response()->json($listDevices->handle($query));
    }
}
