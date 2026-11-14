<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Reports\ActivityBaseline\BuildActivityBaselineExport;
use App\Actions\Reports\ActivityBaseline\BuildFlaggedPeriodsExport;
use App\Actions\Reports\ResolveReportQuery;
use App\Actions\Reports\ResolveReportWindow;
use App\DTO\Reports\ReportQueryDTO;
use App\Enums\ReportTab;
use App\Http\Requests\Reports\ReportsRequest;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsActivityBaselineExportController
{
    public function __construct(
        private readonly ResolveReportWindow $resolveReportWindow,
        private readonly ResolveReportQuery $resolveReportQuery,
        private readonly BuildActivityBaselineExport $buildActivityBaselineExport,
        private readonly BuildFlaggedPeriodsExport $buildFlaggedPeriodsExport,
    ) {}

    public function baseline(ReportsRequest $request, #[CurrentUser] User $user): StreamedResponse
    {
        return $this->buildActivityBaselineExport->handle($user, $this->query($request, $user));
    }

    public function flaggedPeriods(ReportsRequest $request, #[CurrentUser] User $user): StreamedResponse
    {
        return $this->buildFlaggedPeriodsExport->handle($user, $this->query($request, $user));
    }

    private function query(ReportsRequest $request, User $user): ReportQueryDTO
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $this->resolveReportQuery->handle(
            $organization,
            $user,
            $this->resolveReportWindow->handle($request->period(), $request->timezone(), $request->rangeStart(), $request->rangeEnd()),
            ReportTab::ActivityBaseline,
            $request->teamSlugs(),
            $request->personIds(),
            $request->projectIds(),
        );
    }
}
