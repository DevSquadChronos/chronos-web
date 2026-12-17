<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Dashboard\ListArtificialActivityUsers;
use App\Actions\Dashboard\ListSuspiciousCommandUsers;
use App\Actions\Dashboard\ResolveCompanyDashboardQuery;
use App\Enums\SuspiciousActivityPattern;
use App\Http\Requests\Dashboard\CompanyDashboardRequest;
use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class CompanyDashboardSuspiciousActivityUsersController
{
    /**
     * The route only matches suspicious commands and artificial activity.
     */
    public function __invoke(
        CompanyDashboardRequest $request,
        SuspiciousActivityPattern $pattern,
        ResolveCompanyDashboardQuery $resolveQuery,
        ListSuspiciousCommandUsers $listSuspiciousCommandUsers,
        ListArtificialActivityUsers $listArtificialActivityUsers,
    ): JsonResponse {
        Gate::authorize('viewAny', SuspiciousActivityEvent::class);

        /** @var Organization $organization */
        $organization = tenant();

        $query = $resolveQuery->handle($organization, $request);

        return response()->json($pattern === SuspiciousActivityPattern::ArtificialActivity
            ? $listArtificialActivityUsers->handle($query)
            : $listSuspiciousCommandUsers->handle($query));
    }
}
