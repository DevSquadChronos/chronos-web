<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Reports\ReportQueryDTO;
use App\Enums\TimeEntrySource;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

/**
 * Every manual change to the entries in the report, newest first. Entries are matched by their own day, owner and
 * project, deleted ones included, paid time off excluded, and the joined entry columns are exposed as `entry_*` for the log rows.
 */
class QueryManualEditLog
{
    /** @return Builder<TimeEntryAdjustment> */
    public function handle(ReportQueryDTO $query): Builder
    {
        $format = new TimeEntry()->getDateFormat();

        return TimeEntryAdjustment::query()
            ->join('time_entries', function (JoinClause $join): void {
                $join->on('time_entries.id', '=', 'time_entry_adjustments.time_entry_id')
                    ->whereColumn('time_entries.organization_id', 'time_entry_adjustments.organization_id');
            })
            ->whereIn('time_entries.user_id', $query->peopleIds)
            ->where('time_entries.source', '!=', TimeEntrySource::Pto->value)
            ->where('time_entries.started_at', '>=', $query->window->from->format($format))
            ->where('time_entries.started_at', '<', $query->window->to->format($format))
            ->when($query->timeProjectIds() !== null, fn(Builder $builder) => $builder->whereIn('time_entries.project_id', $query->timeProjectIds() ?? []))
            ->select([
                'time_entry_adjustments.*',
                'time_entries.user_id as entry_user_id',
                'time_entries.started_at as entry_started_at',
                'time_entries.ended_at as entry_ended_at',
            ])
            ->orderByDesc('time_entry_adjustments.created_at')
            ->orderByDesc('time_entry_adjustments.id');
    }
}
