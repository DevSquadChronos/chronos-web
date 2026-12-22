<?php

declare(strict_types = 1);

namespace App\Jobs;

use App\Actions\SuspiciousActivity\AlertAdminsOfSuspiciousCommand;
use App\Actions\SuspiciousActivity\EmailAdminsOfCriticalSuspiciousCommand;
use App\Actions\SuspiciousActivity\RecordSuspiciousActivityOccurrence;
use App\Enums\QueuePriority;
use App\Enums\SuspiciousActivityPattern;
use App\Models\SuspiciousActivityEvent;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Encrypted because the details may carry the command text, which must not sit readable in the queue, Horizon or
 * the failed jobs table.
 */
class RecordSuspiciousActivity implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    /** @param array<string, string|null>|null $details */
    public function __construct(
        public readonly int $userId,
        public readonly SuspiciousActivityPattern $pattern,
        public readonly string $clientEventId,
        public readonly CarbonImmutable $occurredAt,
        public readonly ?array $details = null,
        public readonly ?string $subject = null,
        public readonly ?string $computerName = null,
    ) {
        $this->onQueue(QueuePriority::Tracking->value);
    }

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [1, 5, 10];
    }

    public function handle(
        RecordSuspiciousActivityOccurrence $recordSuspiciousActivityOccurrence,
        AlertAdminsOfSuspiciousCommand $alertAdminsOfSuspiciousCommand,
        EmailAdminsOfCriticalSuspiciousCommand $emailAdminsOfCriticalSuspiciousCommand,
    ): void {
        $event = $recordSuspiciousActivityOccurrence->handle(
            $this->userId,
            $this->pattern,
            $this->clientEventId,
            $this->occurredAt,
            $this->details,
            $this->subject,
            $this->computerName,
        );

        if (!$event instanceof SuspiciousActivityEvent || $this->pattern !== SuspiciousActivityPattern::SuspiciousCommand) {
            return;
        }

        $rule = $this->details['rule'] ?? null;

        if ($event->wasRecentlyCreated || $event->wasChanged('status')) {
            $alertAdminsOfSuspiciousCommand->handle($event, $rule);
        }

        $emailAdminsOfCriticalSuspiciousCommand->handle($event, $rule);
    }
}
