<?php

declare(strict_types = 1);

namespace App\Jobs;

use App\Actions\Tracking\ProcessTrackingSubmission;
use App\Enums\QueuePriority;
use App\Models\Organization;
use App\Models\TrackingSubmission;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Drains the pending tracking submissions of one client session, oldest first.
 * One drain per session at a time, so submissions apply in the order accepted.
 */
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

    public function handle(ProcessTrackingSubmission $processTrackingSubmission): void
    {
        while ($submission = TrackingSubmission::query()->pendingForSession($this->clientSessionId)->first()) {
            $processTrackingSubmission->handle($submission);
        }
    }

    /**
     * Runs outside tenancy, so it scopes by organization explicitly. Marks the
     * submission that kept failing so the rest of the session is not blocked.
     */
    public function failed(\Throwable $exception): void
    {
        $organization = Organization::query()->find($this->organizationId);

        if (!$organization instanceof Organization) {
            return;
        }

        $organization->run(function () use ($exception): void {
            $head = TrackingSubmission::query()->pendingForSession($this->clientSessionId)->first();

            if ($head instanceof TrackingSubmission) {
                app(ProcessTrackingSubmission::class)->fail(
                    $head,
                    $exception::class . ': ' . mb_substr($exception->getMessage(), 0, 500),
                );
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
}
