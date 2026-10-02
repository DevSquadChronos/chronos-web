<?php

declare(strict_types = 1);

namespace App\Actions\Tracking;

use App\Enums\TimeEntryAdjustmentAction;
use App\Events\TimeEntryChanged;
use App\Models\Organization;
use App\Models\Screenshot;
use Illuminate\Support\Facades\DB;

class DeleteScreenshot
{
    public function handle(Screenshot $screenshot): void
    {
        if ($screenshot->trashed()) {
            return;
        }

        DB::transaction(function () use ($screenshot) {
            $entry = $screenshot->timeEntry;

            $entry->tracked_seconds = max(0, $entry->tracked_seconds - $screenshot->duration_seconds);
            $entry->save();

            $screenshot->delete();

            /** @var Organization $organization */
            $organization = tenant();

            TimeEntryChanged::dispatch($entry->user_id, $organization->slug, TimeEntryAdjustmentAction::Updated);
        });
    }
}
