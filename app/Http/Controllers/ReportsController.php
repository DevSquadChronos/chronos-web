<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Dashboard\BuildDashboardExportRows;
use App\Actions\Reports\BuildEstimatesReport;
use App\Actions\Reports\BuildEstimateTaskRows;
use App\Actions\Reports\BuildReportFilterOptions;
use App\Actions\Reports\ResolveReportQuery;
use App\Actions\Reports\ResolveReportWindow;
use App\DTO\Reports\EstimateTaskDTO;
use App\Enums\ReportTab;
use App\Http\Requests\Reports\ReportsRequest;
use App\Models\Organization;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsController
{
    public function index(
        ReportsRequest $request,
        ResolveReportWindow $resolveReportWindow,
        ResolveReportQuery $resolveReportQuery,
        BuildReportFilterOptions $buildReportFilterOptions,
        BuildEstimatesReport $buildEstimatesReport,
    ): Response {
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

        return Inertia::render('reports/index', [
            'period'            => $request->period(),
            'tab'               => $query->tab,
            'tabs'              => array_map(fn(ReportTab $tab) => ['value' => $tab->value, 'label' => $tab->label()], ReportTab::cases()),
            'window'            => $query->window->toArray(),
            'timezone'          => $query->window->timezone,
            'hasStoredTimezone' => $user->timezone !== null,
            'scope'             => $query->scope,
            'filters'           => [
                'teams'    => $query->roleSlugs ?? [],
                'people'   => array_map(fn(int $id) => (string) $id, $query->selectedPeopleIds),
                'projects' => array_map(fn(int $id) => (string) $id, $query->projectIds ?? []),
            ],
            ...$buildReportFilterOptions->handle($organization, $query),
            'hasPeople'     => $query->hasPeople(),
            'estimateGroup' => $request->estimateGroup(),
            'estimates'     => $query->tab === ReportTab::Estimates
                ? fn() => $buildEstimatesReport->handle($query, $request->estimateGroup())
                : null,
        ]);
    }

    public function exportEstimates(
        ReportsRequest $request,
        ResolveReportWindow $resolveReportWindow,
        ResolveReportQuery $resolveReportQuery,
        BuildEstimateTaskRows $buildEstimateTaskRows,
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
            ReportTab::Estimates,
            $request->teamSlugs(),
            $request->personIds(),
            $request->projectIds(),
        );

        $tasks = $buildEstimateTaskRows->handle($query)->filter(fn(EstimateTaskDTO $task) => $task->isPointed());

        return response()->streamDownload(
            function () use ($tasks): void {
                $output = fopen('php://output', 'w');

                if ($output === false) {
                    throw new RuntimeException('Unable to open the output stream for the estimates export.');
                }

                fputcsv($output, ['Task', 'Title', 'Sprint', 'Epic', 'Points', 'Estimated h', 'Tracked h'], escape: '');

                foreach ($tasks as $task) {
                    fputcsv($output, [
                        BuildDashboardExportRows::escapeFormula($task->key),
                        BuildDashboardExportRows::escapeFormula($task->name),
                        BuildDashboardExportRows::escapeFormula((string) $task->sprintName),
                        BuildDashboardExportRows::escapeFormula((string) $task->epicName),
                        $task->estimatePoints,
                        $task->estimatePoints * BuildEstimatesReport::SECONDS_PER_POINT / 3600,
                        round($task->trackedSeconds / 3600, 1),
                    ], escape: '');
                }

                fclose($output);
            },
            'estimates-vs-actuals.csv',
            [
                'Content-Type'  => 'text/csv; charset=UTF-8',
                'Cache-Control' => 'no-store, private',
            ],
        );
    }
}
