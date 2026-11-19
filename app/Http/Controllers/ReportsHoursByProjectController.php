<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Reports\BuildHoursByProject;
use App\Actions\Reports\BuildHoursByProjectCsv;
use App\Actions\Reports\ResolveReportQuery;
use App\Actions\Reports\ResolveReportWindow;
use App\Http\Requests\Reports\HoursByProjectExportRequest;
use App\Models\Organization;
use App\Models\User;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsHoursByProjectController
{
    public function export(
        HoursByProjectExportRequest $request,
        ResolveReportWindow $resolveReportWindow,
        ResolveReportQuery $resolveReportQuery,
        BuildHoursByProject $buildHoursByProject,
        BuildHoursByProjectCsv $buildHoursByProjectCsv,
    ): StreamedResponse {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user   = $request->user();
        $window = $resolveReportWindow->handle($request->period(), $request->timezone(), $request->rangeStart(), $request->rangeEnd());
        $query  = $resolveReportQuery->handle(
            $organization,
            $user,
            $window,
            $request->tab(),
            $request->teamSlugs(),
            $request->personIds(),
            $request->projectIds(),
        );

        return $buildHoursByProjectCsv->handle(
            $buildHoursByProject->handle($organization, $query),
            $request->group(),
            "chronos-hours-by-project-{$query->window->startDate}-{$query->window->endDate}.csv",
        );
    }
}
