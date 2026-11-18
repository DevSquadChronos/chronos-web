<?php

declare(strict_types = 1);

namespace App\Jobs;

use App\Actions\ActivitySummary\QueueNextSummaryWindow;
use App\Actions\ActivitySummary\SummarizeOrganizationActivity;
use App\Enums\QueuePriority;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class SummarizeActivityWindow implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $timeout = 1_800;

    public int $tries = 3;

    public int $uniqueFor = 1_800;

    public function __construct(
        public readonly int $organizationId,
        public readonly string $from,
        public readonly string $to,
        bool $backfill = false,
        public readonly bool $catchUp = false,
    ) {
        if ($backfill || $catchUp) {
            $this->onConnection('redis-long-timeout');
            $this->onQueue(QueuePriority::LongTimeout->value);

            return;
        }

        $this->onQueue(QueuePriority::LowPriority);
    }

    public function uniqueId(): string
    {
        return "{$this->organizationId}:{$this->from}";
    }

    public function handle(SummarizeOrganizationActivity $summarizeOrganizationActivity, QueueNextSummaryWindow $queueNextSummaryWindow): void
    {
        /** @var Organization $organization */
        $organization = tenant();

        $summarizeOrganizationActivity->handle(
            $organization,
            CarbonImmutable::parse($this->from, 'UTC'),
            CarbonImmutable::parse($this->to, 'UTC'),
            advanceWatermark: true,
        );

        if ($this->catchUp) {
            $queueNextSummaryWindow->handle($organization);
        }
    }
}
