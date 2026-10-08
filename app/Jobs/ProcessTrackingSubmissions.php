<?php

declare(strict_types = 1);

namespace App\Jobs;

use App\Actions\Tracking\FailTrackingSubmission;
use App\Actions\Tracking\RecordScreenshot;
use App\Actions\Tracking\UpsertTrackingSession;
use App\DTO\Tracking\TrackingSessionSyncDTO;
use App\Enums\QueuePriority;
use App\Enums\TrackingSubmissionStatus;
use App\Enums\TrackingSubmissionType;
use App\Exceptions\Tracking\TrackingSubmissionRejected;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\Task;
use App\Models\TrackingSession;
use App\Models\TrackingSubmission;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProcessTrackingSubmissions implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 0;

    public int $maxExceptions = 3;

    public int $timeout = 30;

    public function __construct(
        public readonly int $organizationId,
        public readonly string $clientSessionId,
    ) {
        $this->onQueue(QueuePriority::Tracking->value);
    }

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [
            new WithoutOverlapping("{$this->organizationId}:{$this->clientSessionId}")
                ->releaseAfter(2)
                ->expireAfter(60),
        ];
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(15);
    }

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [1, 5, 10];
    }

    public function handle(): void
    {
        while ($submission = TrackingSubmission::query()->pendingForSession($this->clientSessionId)->first()) {
            try {
                $this->process($submission);
            } catch (TrackingSubmissionRejected $rejection) {
                $this->failed($rejection);

                return;
            }
        }
    }

    public function failed(\Throwable $exception): void
    {
        $organization = Organization::query()->find($this->organizationId);

        if (!$organization instanceof Organization) {
            return;
        }

        $organization->run(function () use ($exception): void {
            $head = TrackingSubmission::query()->pendingForSession($this->clientSessionId)->first();

            if ($head instanceof TrackingSubmission) {
                app(FailTrackingSubmission::class)->handle(
                    $head,
                    $exception instanceof TrackingSubmissionRejected
                        ? $exception->getMessage()
                        : $exception::class . ': ' . mb_substr($exception->getMessage(), 0, 500),
                );
            }

            if ($exception instanceof TrackingSubmissionRejected) {
                return;
            }

            Log::error('Tracking submission failed after retries.', [
                'submission_id'     => $head?->id,
                'organization_id'   => $this->organizationId,
                'client_session_id' => $this->clientSessionId,
                'exception'         => $exception::class,
            ]);
        });

        self::dispatch($this->organizationId, $this->clientSessionId);
    }

    private function process(TrackingSubmission $submission): void
    {
        DB::transaction(function () use ($submission): void {
            $member = User::query()->find($submission->user_id) ?? throw new TrackingSubmissionRejected('member_missing');

            $this->guard($submission, $member);
            $this->apply($submission, $member);

            $submission->forceFill([
                'status'       => TrackingSubmissionStatus::Processed,
                'processed_at' => now(),
            ])->save();
        });
    }

    private function apply(TrackingSubmission $submission, User $member): void
    {
        match ($submission->type) {
            TrackingSubmissionType::Session    => $this->applySession($submission, $member),
            TrackingSubmissionType::Activity   => $this->applyActivity($submission),
            TrackingSubmissionType::Screenshot => $this->applyScreenshot($submission, $member),
            TrackingSubmissionType::TimeReport => $this->applyTimeReport($submission),
        };
    }

    private function guard(TrackingSubmission $submission, User $member): void
    {
        $organization = Organization::query()->find($submission->organization_id);

        if (!$organization instanceof Organization || !$member->isMemberOf($organization)) {
            throw new TrackingSubmissionRejected('not_a_member');
        }

        $session = $this->sessionOf($submission);

        if ($session instanceof TrackingSession && $session->user_id !== $member->id) {
            throw new TrackingSubmissionRejected('session_owner_mismatch');
        }

        if ($submission->type === TrackingSubmissionType::Session) {
            $taskIsReachable = Task::query()
                ->whereKey((int) $submission->payload['task_id'])
                ->inProjectsForMember($member->id)
                ->exists();

            throw_unless($taskIsReachable, new TrackingSubmissionRejected('task_unavailable'));

            return;
        }

        throw_unless($session instanceof TrackingSession, new TrackingSubmissionRejected('session_missing'));
    }

    private function applySession(TrackingSubmission $submission, User $member): void
    {
        /** @var array{client_session_id: string, task_id: int|string, started_at: string, status: string, periods: array<int, array{started_at: string, ended_at?: ?string}>} $payload */
        $payload = $submission->payload;

        app(UpsertTrackingSession::class)->handle($member, TrackingSessionSyncDTO::fromArray($payload));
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

    private function applyScreenshot(TrackingSubmission $submission, User $member): void
    {
        $payload      = $submission->payload;
        $organization = Organization::query()->findOrFail($submission->organization_id);

        $screenshot = app(RecordScreenshot::class)->handle(
            $this->requireSession($submission),
            $member,
            $member->organizationRole($organization),
            $payload['disk'],
            $payload['path'],
            CarbonImmutable::parse($payload['captured_at']),
            (int) $payload['display_index'],
            $payload['client_id'],
        );

        throw_unless($screenshot instanceof Screenshot, new TrackingSubmissionRejected('no_covering_period'));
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
}
