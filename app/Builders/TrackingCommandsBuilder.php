<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Enums\TrackingCommandStatus;
use App\Models\TrackingCommand;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<TrackingCommand>
 */
class TrackingCommandsBuilder extends Builder
{
    /**
     * Pending commands a desktop app can still claim, compared to the millisecond.
     */
    public function claimable(): self
    {
        return $this
            ->where('status', TrackingCommandStatus::Pending)
            ->where('expires_at', '>', $this->getModel()->freshTimestampString());
    }

    /**
     * Commands this desktop session claimed that it may still claim again, only
     * while the assistant is still waiting for the answer.
     */
    public function reclaimableBy(int $tokenId): self
    {
        return $this
            ->where('status', TrackingCommandStatus::Claimed)
            ->where('claimed_by_token_id', $tokenId)
            ->where('expires_at', '>', now()->subSeconds(TrackingCommand::CLAIMED_GRACE_SECONDS)->format($this->getModel()->getDateFormat()));
    }
}
