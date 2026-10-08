<?php

declare(strict_types = 1);

namespace App\Actions\Tracking;

use App\Enums\TrackingSubmissionStatus;
use App\Enums\TrackingSubmissionType;
use App\Jobs\ProcessTrackingSubmissions;
use App\Models\TrackingSubmission;
use App\Models\User;
use Symfony\Component\HttpFoundation\Response;

class AcceptTrackingSubmission
{
    /**
     * Stores the validated request and queues its drain. If the queue refuses
     * the job the row is removed, so a client retry cannot apply it twice.
     *
     * @param array<string, mixed> $payload
     */
    public function handle(
        User $member,
        TrackingSubmissionType $type,
        string $clientSessionId,
        array $payload,
    ): TrackingSubmission {
        abort_if(
            TrackingSubmission::query()->pendingForSession($clientSessionId)->count() >= config('tracking.max_pending_per_session'),
            Response::HTTP_TOO_MANY_REQUESTS,
            'Too many tracking submissions are waiting to be processed for this session.',
        );

        $submission = TrackingSubmission::query()->create([
            'user_id'           => $member->id,
            'client_session_id' => $clientSessionId,
            'type'              => $type,
            'status'            => TrackingSubmissionStatus::Pending,
            'payload'           => $payload,
            'received_at'       => now(),
        ]);

        try {
            ProcessTrackingSubmissions::dispatch($submission->organization_id, $clientSessionId);
        } catch (\Throwable $exception) {
            $submission->delete();

            throw $exception;
        }

        return $submission;
    }
}
