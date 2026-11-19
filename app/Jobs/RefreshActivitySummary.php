<?php

declare(strict_types = 1);

namespace App\Jobs;

use App\Actions\ActivitySummary\SummarizeActivitySlots;
use App\Actions\ActivitySummary\SummarizeFocusRuns;
use App\Enums\QueuePriority;
use App\Models\ActivitySummaryRefresh;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class RefreshActivitySummary implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $maxExceptions = 3;

    public int $uniqueFor = 600;

    public function __construct(
        public readonly int $organizationId,
        public readonly int $userId,
    ) {
        $this->onQueue(QueuePriority::LowPriority);
    }

    public function uniqueId(): string
    {
        return "{$this->organizationId}:{$this->userId}";
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHour();
    }

    public function handle(SummarizeActivitySlots $summarizeActivitySlots, SummarizeFocusRuns $summarizeFocusRuns): void
    {
        /** @var Organization $organization */
        $organization = tenant();

        $pending = ActivitySummaryRefresh::query()->where('user_id', $this->userId)->orderBy('id')->get();

        if ($pending->isEmpty()) {
            return;
        }

        try {
            foreach ($this->merge($pending) as [$from, $to]) {
                $summarizeActivitySlots->handle($organization, [$this->userId], $from, $to);
                $summarizeFocusRuns->handle($organization, [$this->userId], $from, $to);
            }
        } catch (LockTimeoutException) {
            $this->release(30);

            return;
        }

        ActivitySummaryRefresh::query()->where('user_id', $this->userId)->where('id', '<=', (int) $pending->max('id'))->delete();
    }

    /**
     * @param iterable<ActivitySummaryRefresh> $refreshes
     * @return list<array{CarbonImmutable, CarbonImmutable}> disjoint ranges ordered by start
     */
    private function merge(iterable $refreshes): array
    {
        $ranges = [];

        foreach ($refreshes as $refresh) {
            $ranges[] = [CarbonImmutable::instance($refresh->starts_at), CarbonImmutable::instance($refresh->ends_at)];
        }

        usort($ranges, fn(array $a, array $b) => $a[0] <=> $b[0]);

        $merged = [];

        foreach ($ranges as [$from, $to]) {
            $last = array_key_last($merged);

            if ($last !== null && $from->lessThanOrEqualTo($merged[$last][1])) {
                $merged[$last][1] = $merged[$last][1]->max($to);

                continue;
            }

            $merged[] = [$from, $to];
        }

        return $merged;
    }
}
