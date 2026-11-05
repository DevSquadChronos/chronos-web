<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Reports;

use App\Actions\Reports\ActivityBaseline\BuildActivityBaselineExport;
use App\Actions\Reports\ResolveReportQuery;
use App\Actions\Reports\ResolveReportWindow;
use App\DTO\Reports\ReportQueryDTO;
use App\Enums\ReportTab;
use App\Http\Requests\Reports\ReportsRequest;
use App\Models\Organization;
use App\Models\User;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActivityBaselineExportController
{
    public function __construct(
        private readonly ResolveReportWindow $resolveReportWindow,
        private readonly ResolveReportQuery $resolveReportQuery,
        private readonly BuildActivityBaselineExport $export,
    ) {}

    public function baseline(ReportsRequest $request): StreamedResponse
    {
        return $this->export->baseline($this->viewer($request), $this->query($request));
    }

    public function flaggedPeriods(ReportsRequest $request): StreamedResponse
    {
        return $this->export->flaggedPeriods($this->viewer($request), $this->query($request));
    }

    private function viewer(ReportsRequest $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    /**
     * Resolves the same people, projects and window the Activity baseline tab shows for these filters.
     */
    private function query(ReportsRequest $request): ReportQueryDTO
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $this->resolveReportQuery->handle(
            $organization,
            $this->viewer($request),
            $this->resolveReportWindow->handle($request->period(), $request->timezone(), $request->rangeStart(), $request->rangeEnd()),
            ReportTab::ActivityBaseline,
            $request->teamSlugs(),
            $request->personIds(),
            $request->projectIds(),
        );
    }
}
