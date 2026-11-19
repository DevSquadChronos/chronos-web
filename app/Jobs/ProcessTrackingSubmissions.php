<?php

declare(strict_types = 1);

namespace App\Jobs;

use App\Actions\Tracking\FailTrackingSubmission;
use App\Actions\Tracking\RecordAppUsage;
use App\Actions\Tracking\RecordScreenshot;
use App\Actions\Tracking\UpsertTrackingSession;
use App\DTO\Tracking\ScreenshotCaptureDTO;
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
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;
use Throwable;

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

    public function failed(Throwable $exception): void
    {
        $organization = Organization::query()->find($this->organizationId);

        if (!$organization instanceof Organization) {
            return;
        }

        $organization->run(function () use ($exception): void {
            $head = TrackingSubmission::query()->pendingForSession($this->clientSessionId)->first();

            if ($head instanceof TrackingSubmission) {
                app(FailTrackingSubmission::class)->handle($head, $exception);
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
            $member       = User::query()->find($submission->user_id) ?? throw new TrackingSubmissionRejected('member_missing');
            $organization = Organization::query()->find($submission->organization_id);

            if (!$organization instanceof Organization || !$member->isMemberOf($organization)) {
                throw new TrackingSubmissionRejected('not_a_member');
            }

            $session = TrackingSession::query()->forClientSession($submission->client_session_id)->first();

            if ($session instanceof TrackingSession && $session->user_id !== $member->id) {
                throw new TrackingSubmissionRejected('session_owner_mismatch');
            }

            if ($submission->type === TrackingSubmissionType::Session) {
                $this->applySession($submission, $member);
            } else {
                $this->applyToSession(
                    $submission,
                    $member,
                    $organization,
                    $session ?? throw new TrackingSubmissionRejected('session_missing'),
                );
            }

            $submission->forceFill([
                'status'       => TrackingSubmissionStatus::Processed,
                'processed_at' => now(),
            ])->save();
        });
    }

    /**
     * @throws Throwable
     */
    private function applySession(TrackingSubmission $submission, User $member): void
    {
        $taskIsReachable = Task::query()
            ->whereKey((int) $submission->payload['task_id'])
            ->inProjectsForMember($member->id)
            ->exists();

        throw_unless($taskIsReachable, new TrackingSubmissionRejected('task_unavailable'));

        /** @var array{client_session_id: string, task_id: int|string, started_at: string, status: string, periods: array<int, array{started_at: string, ended_at?: ?string}>} $payload */
        $payload = $submission->payload;

        app(UpsertTrackingSession::class)->handle($member, TrackingSessionSyncDTO::fromArray($payload));
    }

    private function applyToSession(
        TrackingSubmission $submission,
        User $member,
        Organization $organization,
        TrackingSession $session,
    ): void {
        match ($submission->type) {
            TrackingSubmissionType::Activity   => $this->applyActivity($submission, $session),
            TrackingSubmissionType::AppUsage   => $this->applyAppUsage($submission, $session),
            TrackingSubmissionType::Screenshot => $this->applyScreenshot($submission, $member, $organization, $session),
            TrackingSubmissionType::TimeReport => $session->increment('unsynced_elapsed_ms', (int) $submission->payload['elapsed_ms']),
            TrackingSubmissionType::Session    => throw new LogicException('Session submissions are applied without an existing session.'),
        };
    }

    private function applyActivity(TrackingSubmission $submission, TrackingSession $session): void
    {
        Activity::query()->firstOrCreate(
            [
                'tracking_session_id' => $session->id,
                'captured_at'         => CarbonImmutable::parse($submission->payload['captured_at']),
            ],
            [
                'mouse_activity_percent'    => (int) $submission->payload['mouse_activity_percent'],
                'keyboard_activity_percent' => (int) $submission->payload['keyboard_activity_percent'],
                'keystrokes'                => $submission->payload['keystrokes'] ?? null,
                'mouse_movements'           => $submission->payload['mouse_movements'] ?? null,
                'meeting_app'               => $submission->payload['meeting_app'] ?? null,
            ],
        );
    }

    /**
     * @throws Exception
     */
    private function applyAppUsage(TrackingSubmission $submission, TrackingSession $session): void
    {
        /** @var array{captured_at: string, entries: list<array{kind: string, identifier: string, seconds: int}>} $payload */
        $payload = $submission->payload;

        app(RecordAppUsage::class)->handle($session, CarbonImmutable::parse($payload['captured_at']), $payload['entries']);
    }

    /**
     * @throws Throwable
     */
    private function applyScreenshot(
        TrackingSubmission $submission,
        User $member,
        Organization $organization,
        TrackingSession $session,
    ): void {
        /** @var array{disk: string, path: string, captured_at: string, display_index: int|string, client_id: string} $payload */
        $payload = $submission->payload;

        $screenshot = app(RecordScreenshot::class)->handle(
            $session,
            $member,
            $member->organizationRole($organization),
            ScreenshotCaptureDTO::fromArray($payload),
        );

        throw_unless($screenshot instanceof Screenshot, new TrackingSubmissionRejected('no_covering_period'));
    }
}
