<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Dashboard\ListManualTimeUsers;
use App\Actions\Dashboard\ResolveCompanyDashboardQuery;
use App\Http\Requests\Dashboard\CompanyDashboardRequest;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;

class CompanyDashboardManualTimeUsersController
{
    public function __invoke(
        CompanyDashboardRequest $request,
        ResolveCompanyDashboardQuery $resolveQuery,
        ListManualTimeUsers $listUsers,
    ): JsonResponse {
        /** @var Organization $organization */
        $organization = tenant();

        $query = $resolveQuery->handle($organization, $request);

        return response()->json($listUsers->handle($query));
    }
}
