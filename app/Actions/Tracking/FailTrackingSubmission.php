<?php

declare(strict_types = 1);

namespace App\Actions\Tracking;

use App\Enums\TrackingSubmissionStatus;
use App\Enums\TrackingSubmissionType;
use App\Exceptions\Tracking\TrackingSubmissionRejected;
use App\Models\Screenshot;
use App\Models\TrackingSubmission;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class FailTrackingSubmission
{
    public function handle(TrackingSubmission $submission, Throwable $exception): void
    {
        $reason = $exception instanceof TrackingSubmissionRejected
            ? $exception->getMessage()
            : $exception::class . ': ' . mb_substr($exception->getMessage(), 0, 500);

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

    private function discardStoredImage(TrackingSubmission $submission): void
    {
        $path = $submission->payload['path'];

        if (Screenshot::query()->where('path', $path)->exists()) {
            return;
        }

        Storage::disk($submission->payload['disk'])->delete($path);
    }
}
