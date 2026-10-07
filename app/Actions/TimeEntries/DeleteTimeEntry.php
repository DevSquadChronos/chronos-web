<?php

declare(strict_types = 1);

namespace App\Actions\TimeEntries;

use App\Enums\TimeEntryAdjustmentAction;
use App\Events\TimeEntryChanged;
use App\Models\Organization;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeleteTimeEntry
{
    public function __construct(
        private readonly RecordTimeEntryAdjustment $recordAdjustment,
        private readonly SnapshotTimeEntry $snapshot,
    ) {}

    public function handle(TimeEntry $entry, User $actor, string $reason): void
    {
        DB::transaction(function () use ($entry, $actor, $reason): void {
            $this->recordAdjustment->handle(
                $entry,
                $actor,
                TimeEntryAdjustmentAction::Deleted,
                $reason,
                ['before' => $this->snapshot->handle($entry), 'after' => []],
            );

            $entry->delete();

            /** @var Organization $organization */
            $organization = tenant();

            TimeEntryChanged::dispatch($entry->user_id, $organization->slug, TimeEntryAdjustmentAction::Deleted);
        });
    }
}
