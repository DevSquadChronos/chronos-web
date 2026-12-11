<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Reports\ReportQueryDTO;
use App\Enums\ReportTab;
use App\Http\Requests\Reports\ReportsRequest;
use App\Models\Organization;
use App\Models\User;

readonly class ResolveReportQueryFromRequest
{
    public function __construct(
        private ResolveReportQuery  $resolveReportQuery,
        private ResolveReportWindow $resolveReportWindow,
    ) {}

    /** Builds the report window from the request and resolves the query for the viewer; the tab defaults to the requested one. */
    public function handle(Organization $organization, ReportsRequest $request, ?ReportTab $tab = null): ReportQueryDTO
    {
        /** @var User $viewer */
        $viewer = $request->user();

        return $this->resolveReportQuery->handle(
            $organization,
            $viewer,
            $this->resolveReportWindow->handle($request->period(), $request->timezone(), $request->rangeStart(), $request->rangeEnd()),
            $tab ?? $request->tab(),
            $request->teamSlugs(),
            $request->personIds(),
            $request->projectIds(),
        );
    }
}
