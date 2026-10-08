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
}
