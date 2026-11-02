<?php

declare(strict_types = 1);

namespace App\Actions\TimeEntries;

use App\Enums\TimeEntryAdjustmentAction;
use App\Enums\TimeEntrySource;
use App\Events\TimeEntryChanged;
use App\Models\Organization;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class UpdateTimeEntry
{
    public function __construct(
        private readonly RecordTimeEntryAdjustment $recordAdjustment,
        private readonly SnapshotTimeEntry $snapshot,
        private readonly ResolveEntryTask $resolveTask,
    ) {}

    /**
     * @param array{
     *     started_at: CarbonImmutable,
     *     ended_at: CarbonImmutable,
     *     project_id: ?int,
     *     task_id: ?int,
     *     new_task_title: ?string,
     *     reason: string
     * } $attributes
     */
    public function handle(TimeEntry $entry, User $actor, array $attributes): TimeEntry
    {
        return DB::transaction(function () use ($entry, $actor, $attributes): TimeEntry {
            $before   = $this->snapshot->handle($entry);
            $previous = $entry->task;

            $seconds  = (int) $attributes['started_at']->diffInSeconds($attributes['ended_at']);
            $staysPto = $entry->source === TimeEntrySource::Pto && $attributes['project_id'] === null;

            $entry->fill([
                'project_id'           => $attributes['project_id'],
                'task_id'              => $this->resolveTask->handle($attributes['project_id'], $attributes['task_id'], $attributes['new_task_title']),
                'source'               => $staysPto ? TimeEntrySource::Pto : TimeEntrySource::Manual,
                'started_at'           => $attributes['started_at'],
                'ended_at'             => $attributes['ended_at'],
                'captured_seconds'     => $seconds,
                'tracked_seconds'      => $seconds,
                'manually_adjusted_at' => CarbonImmutable::now(),
            ])->save();

            $this->discardOrphanedAdHocTask($previous, $entry);

            $this->recordAdjustment->handle(
                $entry,
                $actor,
                TimeEntryAdjustmentAction::Updated,
                $attributes['reason'],
                ['before' => $before, 'after' => $this->snapshot->handle($entry)],
            );

            /** @var Organization $organization */
            $organization = tenant();

            TimeEntryChanged::dispatch($entry->user_id, $organization->slug, TimeEntryAdjustmentAction::Updated);

            return $entry;
        });
    }

    private function discardOrphanedAdHocTask(?Task $previous, TimeEntry $entry): void
    {
        if (!$previous instanceof Task || !$previous->is_ad_hoc || $previous->id === $entry->task_id) {
            return;
        }

        $previous->delete();
    }
}
