<?php

declare(strict_types = 1);

namespace App\Actions\Tracking;

use App\Enums\TrackingSubmissionType;
use App\Jobs\ProcessTrackingSubmissions;
use App\Models\TrackingSubmission;
use App\Models\User;

class AcceptTrackingSubmission
{
    /**
     * @param array<string, mixed> $payload
     */
    public function handle(
        User $member,
        TrackingSubmissionType $type,
        string $clientSessionId,
        array $payload,
    ): void {
        $submission = TrackingSubmission::query()->create([
            'user_id'           => $member->id,
            'client_session_id' => $clientSessionId,
            'type'              => $type,
            'payload'           => $payload,
            'received_at'       => now(),
        ]);

        ProcessTrackingSubmissions::dispatch($submission->organization_id, $clientSessionId);
    }
}
