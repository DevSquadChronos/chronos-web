<?php

declare(strict_types = 1);

namespace App\Actions\TimeEntries;

use App\Enums\TimeEntryAdjustmentAction;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class UpdateTimeEntry
{
    public function __construct(
        private readonly RecordTimeEntryAdjustment $recordAdjustment,
        private readonly SnapshotTimeEntry $snapshot,
    ) {}

    /**
     * @param array{
     *     started_at: CarbonImmutable,
     *     ended_at: CarbonImmutable,
     *     project_id: int,
     *     task_id: ?int,
     *     reason: string
     * } $attributes
     */
    public function handle(TimeEntry $entry, User $actor, array $attributes): TimeEntry
    {
        return DB::transaction(function () use ($entry, $actor, $attributes): TimeEntry {
            $before = $this->snapshot->handle($entry);

            $seconds = (int) $attributes['started_at']->diffInSeconds($attributes['ended_at']);

            $entry->fill([
                'project_id'           => $attributes['project_id'],
                'task_id'              => $attributes['task_id'],
                'started_at'           => $attributes['started_at'],
                'ended_at'             => $attributes['ended_at'],
                'captured_seconds'     => $seconds,
                'tracked_seconds'      => $seconds,
                'manually_adjusted_at' => CarbonImmutable::now(),
            ])->save();

            $this->recordAdjustment->handle(
                $entry,
                $actor,
                TimeEntryAdjustmentAction::Updated,
                $attributes['reason'],
                ['before' => $before, 'after' => $this->snapshot->handle($entry)],
            );

            return $entry;
        });
    }
}
