<?php

declare(strict_types = 1);

namespace App\Console\Commands;

use App\Actions\ActivitySummary\QueueNextSummaryWindow;
use App\Models\Organization;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('activity-summary:advance')]
#[Description('Summarize the newest activity of every organization, starting from its first sample when never summarized')]
class AdvanceActivitySummary extends Command
{
    public function handle(QueueNextSummaryWindow $queueNextSummaryWindow): int
    {
        $dispatched = 0;
        $failed     = 0;

        Organization::query()->each(function (Organization $organization) use ($queueNextSummaryWindow, &$dispatched, &$failed): void {
            try {
                if ($organization->run(fn(): bool => $queueNextSummaryWindow->handle($organization))) {
                    $dispatched++;
                }
            } catch (Throwable $exception) {
                $failed++;

                Log::error('activity-summary:advance failed for organization', [
                    'organization_id' => $organization->id,
                    'exception'       => $exception,
                ]);
            }
        });

        Log::info('activity-summary:advance complete', ['dispatched' => $dispatched, 'failed' => $failed]);

        $this->info("Dispatched {$dispatched} activity summary window(s); {$failed} failed.");

        return self::SUCCESS;
    }
}
