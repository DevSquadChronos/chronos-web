<?php

declare(strict_types = 1);

namespace App\Actions\TimeEntries;

use App\Enums\TimeEntryAdjustmentAction;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeleteTimeEntry
{
    public function __construct(private readonly RecordTimeEntryAdjustment $recordAdjustment) {}

    public function handle(TimeEntry $entry, User $actor, string $reason): void
    {
        DB::transaction(function () use ($entry, $actor, $reason): void {
            $this->recordAdjustment->handle(
                $entry,
                $actor,
                TimeEntryAdjustmentAction::Deleted,
                $reason,
                ['before' => $this->recordAdjustment->snapshot($entry), 'after' => []],
            );

            $entry->delete();
        });
    }
}
