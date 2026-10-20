<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Enums\TrackingSubmissionStatus;
use App\Enums\TrackingSubmissionType;
use App\Models\TrackingSubmission;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<TrackingSubmission>
 */
class TrackingSubmissionsBuilder extends Builder
{
    public function pendingForSession(string $clientSessionId): self
    {
        return $this
            ->where('client_session_id', $clientSessionId)
            ->where('status', TrackingSubmissionStatus::Pending)
            ->orderBy('id');
    }

    public function pendingSessionFor(string $clientSessionId, int $userId): self
    {
        return $this
            ->pendingForSession($clientSessionId)
            ->where('user_id', $userId)
            ->where('type', TrackingSubmissionType::Session);
    }

    public function pastRetention(): self
    {
        return $this->where(fn(Builder $query) => $query
            ->where(fn(Builder $processed) => $processed
                ->where('status', TrackingSubmissionStatus::Processed)
                ->where('processed_at', '<=', now()->subDays(config('tracking.processed_retention_days'))))
            ->orWhere(fn(Builder $failed) => $failed
                ->where('status', TrackingSubmissionStatus::Failed)
                ->where('updated_at', '<=', now()->subDays(config('tracking.failed_retention_days')))));
    }
}
