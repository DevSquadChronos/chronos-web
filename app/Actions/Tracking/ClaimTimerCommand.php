<?php

declare(strict_types = 1);

namespace App\Actions\Tracking;

use App\Enums\TrackingCommandStatus;
use App\Models\TrackingCommand;

/**
 * The first desktop app to claim a pending command runs it; any other desktop
 * app of the member, or one that answers after it expired, is turned away. The
 * desktop app that claimed it may claim it again while the assistant still
 * waits, so a claim whose answer was lost on the network can be retried.
 */
class ClaimTimerCommand
{
    public function handle(TrackingCommand $command, int $tokenId): bool
    {
        $claimed = TrackingCommand::query()
            ->whereKey($command->id)
            ->claimable()
            ->update(['status' => TrackingCommandStatus::Claimed, 'claimed_by_token_id' => $tokenId, 'claimed_at' => $command->freshTimestampString()]);

        $command->refresh();

        return $claimed === 1 || TrackingCommand::query()->whereKey($command->id)->reclaimableBy($tokenId)->exists();
    }
}
