<?php

declare(strict_types = 1);

namespace App\Console\Commands;

use App\Jobs\SummarizeActivityWindow;
use App\Models\Activity;
use App\Models\ActivitySlot;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('activity-summary:advance')]
#[Description('Summarize the newest activity of every organization, starting from its first sample when never summarized')]
class AdvanceActivitySummary extends Command
{
    public const int GRACE_MINUTES = 15;

    private const int MAX_HOURS_PER_RUN = 24;

    public function handle(): int
    {
        $until      = ActivitySlot::slotStart(CarbonImmutable::now()->subMinutes(self::GRACE_MINUTES));
        $dispatched = 0;
        $failed     = 0;

        Organization::query()->each(function (Organization $organization) use ($until, &$dispatched, &$failed): void {
            try {
                $from = $organization->run(fn(): ?CarbonImmutable => $this->summarizeFrom($organization));

                if ($from === null || $from->greaterThanOrEqualTo($until)) {
                    return;
                }

                $to = $until->min($from->addHours(self::MAX_HOURS_PER_RUN));

                $organization->run(function () use ($organization, $from, $to): void {
                    SummarizeActivityWindow::dispatch($organization->id, $from->toDateTimeString(), $to->toDateTimeString());
                });
                $dispatched++;
            } catch (Throwable $exception) {
                $failed++;

                Log::error('activity-summary:advance failed for organization', [
                    'organization_id' => $organization->id,
                    'exception'       => $exception,
                ]);
            }
        });

        Log::info('activity-summary:advance complete', ['dispatched' => $dispatched, 'failed' => $failed, 'until' => $until->toDateTimeString()]);

        $this->info("Dispatched {$dispatched} activity summary window(s) up to {$until->toDateTimeString()}; {$failed} failed.");

        return self::SUCCESS;
    }

    /**
     * Where the next window starts: the summarized-until mark, or for an organization never summarized, the slot of its
     * first activity sample, so its whole history is summarized from the start. Null while it has no activity at all.
     */
    private function summarizeFrom(Organization $organization): ?CarbonImmutable
    {
        if ($organization->activity_summarized_until !== null) {
            return $organization->activity_summarized_until;
        }

        $firstCapturedAt = Activity::query()->min('captured_at');

        return $firstCapturedAt === null ? null : ActivitySlot::slotStart(CarbonImmutable::parse($firstCapturedAt, 'UTC'));
    }
}
