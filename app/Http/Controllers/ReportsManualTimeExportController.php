<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Reports\ExportManualEditLog;
use App\Actions\Reports\ExportManualTimeSummary;
use App\Actions\Reports\ResolveReportQueryFromRequest;
use App\DTO\Reports\ReportQueryDTO;
use App\Enums\ReportTab;
use App\Http\Requests\Reports\ReportsRequest;
use App\Models\Organization;
use Symfony\Component\HttpFoundation\StreamedResponse;

readonly class ReportsManualTimeExportController
{
    public function __construct(private ResolveReportQueryFromRequest $resolveReportQuery) {}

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

        return $this->resolveReportQuery->handle($organization, $request, ReportTab::ManualTime);
    }
}
