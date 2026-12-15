<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\Actions\Reports\ActivityBaseline\BuildActivityBaselineReport;
use App\DTO\Reports\ManualEditLogEntryDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\DTO\Reports\TodayQueryDTO;
use App\Enums\EstimateGroup;
use App\Enums\ReportTab;
use App\Http\Resources\Reports\BaselineRowResource;
use App\Http\Resources\Reports\TodayRowResource;
use App\Models\Organization;
use App\Models\TimeEntryAdjustment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\DeferProp;
use Inertia\Inertia;

/**
 * The props of the Reports tab being viewed. Only that tab gets its data, and every report is deferred or lazy so the
 * page loads before the numbers are built.
 */
class BuildReportTabProps
{
    private const int EDIT_LOG_PER_PAGE = 25;

    public function __construct(
        private readonly BuildOverviewReport $buildOverviewReport,
        private readonly BuildHoursByProject $buildHoursByProject,
        private readonly BuildTodayReport $buildTodayReport,
        private readonly BuildActivityBaselineReport $buildActivityBaselineReport,
        private readonly BuildManualTimeSummary $buildManualTimeSummary,
        private readonly QueryManualEditLog $queryManualEditLog,
        private readonly BuildManualEditLogEntry $buildManualEditLogEntry,
        private readonly BuildPaidTimeOffReport $buildPaidTimeOffReport,
        private readonly BuildEstimatesReport $buildEstimatesReport,
        private readonly BuildAppsMeetingsReport $buildAppsMeetingsReport,
        private readonly BuildSuspiciousActivityReport $buildSuspiciousActivityReport,
    ) {}

    /**
     * @return array<string, DeferProp|Closure|null>
     */
    public function handle(Organization $organization, User $user, ReportQueryDTO $query, EstimateGroup $estimateGroup): array
    {
        return [
            'estimates' => $query->tab === ReportTab::Estimates
                ? fn() => $this->buildEstimatesReport->handle($query, $estimateGroup)
                : null,
            ...$this->overviewSections($organization, $query),
            ...$this->todayProps($organization, $query),
            ...$this->baselineProps($user, $query),
            ...$this->manualTimeProps($query),
            ...$this->paidTimeOffProps($query),
            ...$this->appsMeetingsProps($query),
            ...$this->suspiciousActivityProps($query),
        ];
    }

    /** @return array<string, DeferProp> */
    private function overviewSections(Organization $organization, ReportQueryDTO $query): array
    {
        if ($query->tab !== ReportTab::Overview || !$query->hasPeople()) {
            return [];
        }

        return [
            'overview'       => Inertia::defer(fn() => $this->buildOverviewReport->handle($query)->toArray()),
            'hoursByProject' => Inertia::defer(fn() => $this->buildHoursByProject->handle($organization, $query)->toArray(), 'hoursByProject', true),
        ];
    }

    /**
     * The Today tab always shows the current day: the report period does not apply, the team, person and project filters do.
     *
     * @return array<string, DeferProp>
     */
    private function todayProps(Organization $organization, ReportQueryDTO $query): array
    {
        if ($query->tab !== ReportTab::Today) {
            return [];
        }

        $todayQuery = new TodayQueryDTO(
            visibleUserIds: $query->offeredPeopleIds ?? $query->visiblePeopleIds,
            visibleProjectIds: $query->visibleProjectIds,
            projectIds: $query->projectIds,
            roleSlugs: $query->roleSlugs,
            userIds: $query->selectedPeopleIds,
        );

        return [
            'today' => Inertia::defer(fn(): array => TodayRowResource::collection(
                $this->buildTodayReport->handle($organization, $todayQuery, CarbonImmutable::instance(now())),
            )->resolve()),
        ];
    }

    /** @return array<string, DeferProp> */
    private function appsMeetingsProps(ReportQueryDTO $query): array
    {
        if ($query->tab !== ReportTab::AppsMeetings) {
            return [];
        }

        return ['appsMeetings' => Inertia::defer(fn(): array => $this->buildAppsMeetingsReport->handle($query))];
    }

    /** @return array<string, DeferProp> */
    private function baselineProps(User $user, ReportQueryDTO $query): array
    {
        if ($query->tab !== ReportTab::ActivityBaseline) {
            return [];
        }

        return [
            'baseline' => Inertia::defer(fn(): array => BaselineRowResource::collection(
                $this->buildActivityBaselineReport->handle($user, $query),
            )->resolve()),
        ];
    }

    /** @return array<string, DeferProp> */
    private function manualTimeProps(ReportQueryDTO $query): array
    {
        if ($query->tab !== ReportTab::ManualTime || !$query->hasPeople()) {
            return [];
        }

        return [
            'manualTimeSummary' => Inertia::defer(fn() => $this->buildManualTimeSummary->handle($query)->toArray(), 'manual-time'),
            'manualEditLog'     => Inertia::defer(fn() => $this->manualEditLog($query), 'manual-time'),
        ];
    }

    /** @return array<string, DeferProp> */
    private function paidTimeOffProps(ReportQueryDTO $query): array
    {
        if ($query->tab !== ReportTab::PaidTimeOff || !$query->hasPeople()) {
            return [];
        }

        return ['paidTimeOff' => Inertia::defer(fn(): array => $this->buildPaidTimeOffReport->handle($query), 'paid-time-off')];
    }

    /** @return array<string, DeferProp> */
    private function suspiciousActivityProps(ReportQueryDTO $query): array
    {
        if ($query->tab !== ReportTab::SuspiciousActivity || !$query->hasPeople()) {
            return [];
        }

        return [
            'suspiciousActivity' => Inertia::defer(fn() => $this->buildSuspiciousActivityReport->handle($query)->toArray(), 'suspicious-activity'),
        ];
    }

    /** @return LengthAwarePaginator<int, ManualEditLogEntryDTO> */
    private function manualEditLog(ReportQueryDTO $query): LengthAwarePaginator
    {
        $page = $this->queryManualEditLog->handle($query)
            ->paginate(self::EDIT_LOG_PER_PAGE, pageName: 'log_page')
            ->withQueryString();

        $names = User::query()
            ->whereKey(collect($page->items())->flatMap(fn(TimeEntryAdjustment $adjustment) => [$adjustment->user_id, $adjustment->getAttribute('entry_user_id')])->unique()->all())
            ->pluck('name', 'id')
            ->all();

        return $page->through(fn(TimeEntryAdjustment $adjustment) => $this->buildManualEditLogEntry->handle($adjustment, $query->window->timezone, $names));
    }
}
