<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Reports\ExportManualEditLog;
use App\Actions\Reports\ExportManualTimeSummary;
use App\Actions\Reports\ResolveReportQuery;
use App\Actions\Reports\ResolveReportWindow;
use App\DTO\Reports\ReportQueryDTO;
use App\Enums\ReportTab;
use App\Http\Requests\Reports\ReportsRequest;
use App\Models\Organization;
use App\Models\User;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsManualTimeExportController
{
    public function __construct(
        private readonly ResolveReportWindow $resolveReportWindow,
        private readonly ResolveReportQuery $resolveReportQuery,
    ) {}

    public function summary(ReportsRequest $request, ExportManualTimeSummary $export): StreamedResponse
    {
        return $export->handle($this->query($request));
    }

    public function log(ReportsRequest $request, ExportManualEditLog $export): StreamedResponse
    {
        return $export->handle($this->query($request));
    }

    private function query(ReportsRequest $request): ReportQueryDTO
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = $request->user();

        return $this->resolveReportQuery->handle(
            $organization,
            $user,
            $this->resolveReportWindow->handle($request->period(), $request->timezone(), $request->rangeStart(), $request->rangeEnd()),
            ReportTab::ManualTime,
            $request->teamSlugs(),
            $request->personIds(),
            $request->projectIds(),
        );
    }
}
