<?php

declare(strict_types = 1);

namespace App\Actions\Tracking;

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

            if ($entry !== null) {
                $entry->tracked_seconds = max(0, $entry->tracked_seconds - $screenshot->duration_seconds);
                $entry->save();
            }

            $screenshot->delete();
        });
    }
}
