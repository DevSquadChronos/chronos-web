<?php

declare(strict_types = 1);

namespace App\Actions\TimeEntries;

use App\Enums\TimeEntryAdjustmentAction;
use App\Enums\TimeEntrySource;
use App\Events\TimeEntryChanged;
use App\Models\Organization;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CreateTimeEntry
{
    public function __construct(
        private readonly RecordTimeEntryAdjustment $recordAdjustment,
        private readonly ResolveEntryTask $resolveTask,
        private readonly SnapshotTimeEntry $snapshot,
    ) {}

    /**
     * @param array{
     *     started_at: CarbonImmutable,
     *     ended_at: CarbonImmutable,
     *     project_id: ?int,
     *     task_id: ?int,
     *     new_task_title: ?string,
     *     reason: string,
     *     source?: TimeEntrySource
     * } $attributes
     * @param ?TimeEntry $splitFrom the entry an overwrite split, when this one is its re-created tail
     */
    public function handle(User $owner, User $actor, array $attributes, ?TimeEntry $splitFrom = null): TimeEntry
    {
        return DB::transaction(function () use ($owner, $actor, $attributes, $splitFrom): TimeEntry {
            $seconds = (int) $attributes['started_at']->diffInSeconds($attributes['ended_at']);

            /** @var TimeEntry $entry */
            $entry = TimeEntry::query()->create([
                'project_id'           => $attributes['project_id'],
                'task_id'              => $this->resolveTask->handle($attributes['project_id'], $attributes['task_id'], $attributes['new_task_title']),
                'source'               => $attributes['source'] ?? TimeEntrySource::Manual,
                'user_id'              => $owner->id,
                'started_at'           => $attributes['started_at'],
                'ended_at'             => $attributes['ended_at'],
                'captured_seconds'     => $seconds,
                'tracked_seconds'      => $seconds,
                'manually_adjusted_at' => CarbonImmutable::now(),
            ]);

            $this->recordAdjustment->handle(
                $entry,
                $actor,
                TimeEntryAdjustmentAction::Created,
                $attributes['reason'],
                [
                    'before' => [],
                    'after'  => [
                        ...$this->snapshot->handle($entry),
                        ...($splitFrom instanceof TimeEntry ? ['split_from' => $splitFrom->id] : []),
                    ],
                ],
            );

            /** @var Organization $organization */
            $organization = tenant();

            TimeEntryChanged::dispatch($owner->id, $organization->slug, TimeEntryAdjustmentAction::Created);

            return $entry;
        });
    }
}
