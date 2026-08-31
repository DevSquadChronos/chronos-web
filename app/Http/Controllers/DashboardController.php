<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Dashboard\BuildDashboardFilterOptions;
use App\Actions\Dashboard\ResolveDashboardVisibility;
use App\Http\Requests\DashboardRequest;
use App\Models\Organization;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController
{
    public function __invoke(
        DashboardRequest $request,
        ResolveDashboardVisibility $resolveDashboardVisibility,
        BuildDashboardFilterOptions $buildDashboardFilterOptions,
    ): Response {
        /** @var Organization $organization */
        $organization = tenant();

        $visibility = $resolveDashboardVisibility->handle($organization, auth()->user());

        $project          = $request->project($visibility['projectIds']);
        $personVisibleIds = $buildDashboardFilterOptions->personVisibleIds($visibility['userIds'], $project);
        $person           = $request->person($personVisibleIds);

        return Inertia::render('dashboard', [
            'range'   => $request->range(),
            'filters' => [
                'project' => $project !== null ? (string) $project : null,
                'role'    => $request->role($visibility['canFilterByRole']),
                'person'  => $person !== null ? (string) $person : null,
            ],
            ...$buildDashboardFilterOptions->handle($organization, $visibility['projectIds'], $personVisibleIds),
            'canFilterByPerson' => $visibility['canFilterByPerson'],
            'canFilterByRole'   => $visibility['canFilterByRole'],
        ]);
    }
}
