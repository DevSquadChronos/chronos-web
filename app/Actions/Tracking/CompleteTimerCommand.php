<?php

declare(strict_types = 1);

namespace App\Actions\Tracking;

use App\Enums\TrackingCommandOutcome;
use App\Enums\TrackingCommandStatus;
use App\Models\TrackingCommand;

/**
 * Records what the desktop app did with a command it claimed. Only the desktop
 * app that claimed it can report.
 */
class CompleteTimerCommand
{
    public function handle(TrackingCommand $command, TrackingCommandOutcome $outcome, int $tokenId): bool
    {
        $completed = TrackingCommand::query()
            ->whereKey($command->id)
            ->where('status', TrackingCommandStatus::Claimed)
            ->where('claimed_by_token_id', $tokenId)
            ->update([
                'status'       => TrackingCommandStatus::Completed,
                'outcome'      => $outcome,
                'completed_at' => $command->freshTimestampString(),
            ]);

        $command->refresh();

        return $completed === 1;
    }
}
