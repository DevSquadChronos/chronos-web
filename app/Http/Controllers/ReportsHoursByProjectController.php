<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Reports\BuildHoursByProject;
use App\Actions\Reports\BuildHoursByProjectCsv;
use App\Actions\Reports\ResolveReportQueryFromRequest;
use App\Http\Requests\Reports\HoursByProjectExportRequest;
use App\Models\Organization;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsHoursByProjectController
{
    public function export(
        HoursByProjectExportRequest $request,
        ResolveReportQueryFromRequest $resolveReportQuery,
        BuildHoursByProject $buildHoursByProject,
        BuildHoursByProjectCsv $buildHoursByProjectCsv,
    ): StreamedResponse {
        /** @var Organization $organization */
        $organization = tenant();

        $query = $resolveReportQuery->handle($organization, $request);

        return $buildHoursByProjectCsv->handle(
            $buildHoursByProject->handle($organization, $query),
            $request->group(),
            "chronos-hours-by-project-{$query->window->startDate}-{$query->window->endDate}.csv",
        );
    }
}
