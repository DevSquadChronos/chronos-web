<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Dashboard\ListOverworkSignalUsers;
use App\Actions\Dashboard\ResolveCompanyDashboardQuery;
use App\Enums\OverworkSignal;
use App\Http\Requests\Dashboard\CompanyDashboardRequest;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;

class CompanyDashboardOverworkUsersController
{
    public function __invoke(
        CompanyDashboardRequest $request,
        OverworkSignal $signal,
        ResolveCompanyDashboardQuery $resolveQuery,
        ListOverworkSignalUsers $listUsers,
    ): JsonResponse {
        /** @var Organization $organization */
        $organization = tenant();

        $query = $resolveQuery->handle($organization, $request);

        return response()->json($listUsers->handle($query, $signal));
    }
}
