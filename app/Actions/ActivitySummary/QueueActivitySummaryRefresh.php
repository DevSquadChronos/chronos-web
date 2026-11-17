<?php

declare(strict_types = 1);

namespace App\Actions\ActivitySummary;

use App\Jobs\RefreshActivitySummary;
use App\Models\ActivitySummaryRefresh;
use App\Models\Organization;
use Carbon\CarbonImmutable;

class QueueActivitySummaryRefresh
{
    public const int DELAY_SECONDS = 20;

    public function handle(Organization $organization, int $userId, CarbonImmutable $startsAt, CarbonImmutable $endsAt): void
    {
        $summarizedUntil = $organization->activity_summarized_until;

        if ($summarizedUntil === null) {
            return;
        }

        $endsAt = $endsAt->min($summarizedUntil);

        if ($startsAt->greaterThanOrEqualTo($endsAt)) {
            return;
        }

        ActivitySummaryRefresh::query()->create([
            'user_id'   => $userId,
            'starts_at' => $startsAt,
            'ends_at'   => $endsAt,
        ]);

        RefreshActivitySummary::dispatch($organization->id, $userId)->delay(self::DELAY_SECONDS);
    }
}
