<?php

declare(strict_types = 1);

namespace App\Jobs;

use App\Actions\ActivitySummary\QueueNextSummaryWindow;
use App\Actions\ActivitySummary\SummarizeActivitySlots;
use App\Actions\ActivitySummary\SummarizeOrganizationActivity;
use App\Enums\QueueConnection;
use App\Enums\QueuePriority;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class SummarizeActivityWindow implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $timeout = 60;

    public int $maxExceptions = 3;

    public int $uniqueFor = SummarizeActivitySlots::LOCK_SECONDS;

    public function __construct(
        public readonly int $organizationId,
        public readonly string $from,
        public readonly string $to,
        bool $backfill = false,
        public readonly bool $catchUp = false,
    ) {
        if ($backfill || $catchUp) {
            $this->timeout = 600;
            $this->onConnection(QueueConnection::LongTimeout->value);
            $this->onQueue(QueuePriority::LongTimeout->value);

            return;
        }

        $this->onQueue(QueuePriority::LowPriority);
    }

    public function uniqueId(): string
    {
        return "{$this->organizationId}:{$this->from}";
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHour();
    }

    public function handle(SummarizeOrganizationActivity $summarizeOrganizationActivity, QueueNextSummaryWindow $queueNextSummaryWindow): void
    {
        /** @var Organization $organization */
        $organization = tenant();

        try {
            $summarizeOrganizationActivity->handle(
                $organization,
                CarbonImmutable::parse($this->from, 'UTC'),
                CarbonImmutable::parse($this->to, 'UTC'),
                advanceWatermark: true,
            );
        } catch (LockTimeoutException) {
            $this->release(30);

            return;
        }

        if ($this->catchUp) {
            $queueNextSummaryWindow->handle($organization);
        }
    }
}
