<?php

declare(strict_types = 1);

namespace App\Actions\TimeEntries;

use App\Enums\TimeEntryAdjustmentAction;
use App\Enums\TimeEntrySource;
use App\Events\TimeEntryChanged;
use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

readonly class UpdateTimeEntry
{
    public function __construct(
        private RecordTimeEntryAdjustment $recordAdjustment,
        private SnapshotTimeEntry         $snapshot,
        private ResolveEntryTask          $resolveTask,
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
     * @throws Throwable
     */
    public function handle(TimeEntry $entry, User $actor, array $attributes): TimeEntry
    {
        return DB::transaction(function () use ($entry, $actor, $attributes): TimeEntry {
            $before   = $this->snapshot->handle($entry);
            $previous = $entry->task;

            $entry->fill([
                'project_id' => $attributes['project_id'],
                'task_id'    => $this->resolveTask->handle($attributes['project_id'], $attributes['task_id'], $attributes['new_task_title']),
                'source'     => TimeEntrySource::Manual,
                ...$this->rangeAndCountedTime($entry, $attributes['started_at'], $attributes['ended_at']),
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

    /**
     * Keeps the counted time when the range stays the same, so time removed by deleting
     * screencasts is never given back. A new range counts its length minus the deleted
     * screencasts it still covers.
     *
     * @return array{started_at?: CarbonImmutable, ended_at?: CarbonImmutable, captured_seconds?: int, tracked_seconds?: int}
     */
    private function rangeAndCountedTime(TimeEntry $entry, CarbonImmutable $startedAt, CarbonImmutable $endedAt): array
    {
        if ($entry->started_at->equalTo($startedAt) && $entry->ended_at?->equalTo($endedAt) === true) {
            return [];
        }

        $seconds = (int) $startedAt->diffInSeconds($endedAt);

        return [
            'started_at'       => $startedAt,
            'ended_at'         => $endedAt,
            'captured_seconds' => $seconds,
            'tracked_seconds'  => max(0, $seconds - Screenshot::discardedSecondsWithin($entry->id, $startedAt, $endedAt)),
        ];
    }

    private function discardOrphanedAdHocTask(?Task $previous, TimeEntry $entry): void
    {
        if (!$previous instanceof Task || !$previous->is_ad_hoc || $previous->id === $entry->task_id) {
            return;
        }

        $previous->delete();
    }
}
