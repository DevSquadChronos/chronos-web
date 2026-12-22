<?php

declare(strict_types = 1);

namespace App\Jobs;

use App\Actions\SuspiciousActivity\RecordSuspiciousActivityOccurrence;
use App\Enums\GitRemoteAction;
use App\Enums\QueuePriority;
use App\Enums\SuspiciousActivityPattern;
use App\Models\GitRemoteEvent;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RecordGitRemoteEvent implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    /**
     * @param array{action: GitRemoteAction, repository_path: string, remote_name: string, url: string, previous_url: ?string, occurred_at: CarbonImmutable} $attributes
     */
    public function __construct(
        public readonly int $userId,
        public readonly string $clientEventId,
        public readonly array $attributes,
        public readonly ?string $computerName = null,
    ) {
        $this->onQueue(QueuePriority::Tracking->value);
    }

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [1, 5, 10];
    }

    public function handle(RecordSuspiciousActivityOccurrence $recordSuspiciousActivityOccurrence): void
    {
        GitRemoteEvent::query()->createOrFirst(
            ['user_id' => $this->userId, 'client_event_id' => $this->clientEventId],
            $this->attributes,
        );

        $recordSuspiciousActivityOccurrence->handle(
            $this->userId,
            SuspiciousActivityPattern::GitRemoteChanged,
            $this->clientEventId,
            $this->attributes['occurred_at'],
            subject: $this->attributes['remote_name'],
            computerName: $this->computerName,
        );
    }
}
