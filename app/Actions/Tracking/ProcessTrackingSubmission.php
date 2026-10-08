<?php

declare(strict_types = 1);

namespace App\Actions\Tracking;

use App\DTO\Tracking\TrackingSessionSyncDTO;
use App\Enums\TrackingSubmissionStatus;
use App\Enums\TrackingSubmissionType;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\Task;
use App\Models\TrackingSession;
use App\Models\TrackingSubmission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ProcessTrackingSubmission
{
    public function __construct(
        private readonly UpsertTrackingSession $upsertTrackingSession,
        private readonly UploadScreenshot $uploadScreenshot,
    ) {}

    /**
     * Applies one accepted submission and marks it processed in the same
     * transaction, so a retried job can never apply it twice. A submission
     * that can no longer be applied is marked failed with the reason.
     */
    public function handle(TrackingSubmission $submission): void
    {
        DB::transaction(function () use ($submission): void {
            $member = User::query()->find($submission->user_id);

            $failure = $member instanceof User
                ? $this->rejection($submission, $member) ?? $this->apply($submission, $member)
                : 'member_missing';

            if ($failure !== null) {
                $this->fail($submission, $failure);

                return;
            }

            $submission->forceFill([
                'status'       => TrackingSubmissionStatus::Processed,
                'processed_at' => now(),
            ])->save();
        });
    }

    private function apply(TrackingSubmission $submission, User $member): ?string
    {
        if ($submission->type === TrackingSubmissionType::Screenshot) {
            return $this->applyScreenshot($submission, $member);
        }

        match ($submission->type) {
            TrackingSubmissionType::Session    => $this->applySession($submission, $member),
            TrackingSubmissionType::Activity   => $this->applyActivity($submission),
            TrackingSubmissionType::TimeReport => $this->applyTimeReport($submission),
        };

        return null;
    }

    /**
     * Re-checks what can change between acceptance and processing: membership,
     * task access and who owns the session.
     */
    private function rejection(TrackingSubmission $submission, User $member): ?string
    {
        $organization = Organization::query()->find($submission->organization_id);

        if (!$organization instanceof Organization || !$member->isMemberOf($organization)) {
            return 'not_a_member';
        }

        $session = $this->sessionOf($submission);

        if ($session instanceof TrackingSession && $session->user_id !== $member->id) {
            return 'session_owner_mismatch';
        }

        if ($submission->type === TrackingSubmissionType::Session) {
            $taskIsReachable = Task::query()
                ->whereKey((int) $submission->payload['task_id'])
                ->inProjectsForMember($member->id)
                ->exists();

            return $taskIsReachable ? null : 'task_unavailable';
        }

        return $session instanceof TrackingSession ? null : 'session_missing';
    }

    private function applySession(TrackingSubmission $submission, User $member): void
    {
        /** @var array{client_session_id: string, task_id: int|string, started_at: string, status: string, periods: array<int, array{started_at: string, ended_at?: ?string}>} $payload */
        $payload = $submission->payload;

        $this->upsertTrackingSession->handle($member, TrackingSessionSyncDTO::fromArray($payload));
    }

    private function applyActivity(TrackingSubmission $submission): void
    {
        $session = $this->requireSession($submission);

        Activity::query()->firstOrCreate(
            [
                'tracking_session_id' => $session->id,
                'captured_at'         => CarbonImmutable::parse($submission->payload['captured_at']),
            ],
            [
                'mouse_activity_percent'    => (int) $submission->payload['mouse_activity_percent'],
                'keyboard_activity_percent' => (int) $submission->payload['keyboard_activity_percent'],
            ],
        );
    }

    private function applyScreenshot(TrackingSubmission $submission, User $member): ?string
    {
        $payload      = $submission->payload;
        $organization = Organization::query()->findOrFail($submission->organization_id);

        $screenshot = $this->uploadScreenshot->record(
            $this->requireSession($submission),
            $member,
            $member->organizationRole($organization),
            $payload['disk'],
            $payload['path'],
            CarbonImmutable::parse($payload['captured_at']),
            (int) $payload['display_index'],
            $payload['client_id'],
        );

        return $screenshot instanceof Screenshot ? null : 'no_covering_period';
    }

    private function applyTimeReport(TrackingSubmission $submission): void
    {
        $this->requireSession($submission)->increment('unsynced_elapsed_ms', (int) $submission->payload['elapsed_ms']);
    }

    private function sessionOf(TrackingSubmission $submission): ?TrackingSession
    {
        return TrackingSession::query()->forClientSession($submission->client_session_id)->first();
    }

    private function requireSession(TrackingSubmission $submission): TrackingSession
    {
        return $this->sessionOf($submission) ?? throw new \LogicException('Tracking session missing after the guard passed.');
    }

    public function fail(TrackingSubmission $submission, string $reason): void
    {
        if ($submission->type === TrackingSubmissionType::Screenshot) {
            $this->discardStoredImage($submission);
        }

        $submission->forceFill([
            'status'  => TrackingSubmissionStatus::Failed,
            'failure' => $reason,
        ])->save();

        Log::warning('Tracking submission could not be applied.', [
            'submission_id'     => $submission->id,
            'organization_id'   => $submission->organization_id,
            'user_id'           => $submission->user_id,
            'client_session_id' => $submission->client_session_id,
            'type'              => $submission->type->value,
            'reason'            => $reason,
        ]);
    }

    /**
     * The image is written when the request is accepted. If it will never be
     * recorded it is removed, unless an earlier upload of the same capture
     * already owns that path.
     */
    private function discardStoredImage(TrackingSubmission $submission): void
    {
        $path = $submission->payload['path'];

        if (Screenshot::query()->where('path', $path)->exists()) {
            return;
        }

        Storage::disk($submission->payload['disk'])->delete($path);
    }
}
