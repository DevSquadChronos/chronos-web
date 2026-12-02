<?php

declare(strict_types = 1);

namespace App\Actions\ActivitySummary;

use App\Jobs\SummarizeActivityWindow;
use App\Models\Activity;
use App\Models\ActivitySlot;
use App\Models\Organization;
use Carbon\CarbonImmutable;

class QueueNextSummaryWindow
{
    public const int GRACE_MINUTES = 15;

    private const int CATCH_UP_AFTER_HOURS = 24;

    public function handle(Organization $organization): bool
    {
        $until = ActivitySlot::slotStart(CarbonImmutable::now()->subMinutes(self::GRACE_MINUTES));
        $from  = $this->summarizeFrom($organization);

        if ($from === null || $from->greaterThanOrEqualTo($until)) {
            return false;
        }

        $catchingUp = $from->diffInHours($until) > self::CATCH_UP_AFTER_HOURS;
        $to         = $catchingUp ? $until->min($from->addMonthNoOverflow()) : $until;

        SummarizeActivityWindow::dispatch($organization->id, $from->toDateTimeString(), $to->toDateTimeString(), catchUp: $catchingUp);

        return true;
    }

    private function summarizeFrom(Organization $organization): ?CarbonImmutable
    {
        $summarizedUntil = $organization->fresh()?->activity_summarized_until;

        if ($summarizedUntil !== null) {
            return $summarizedUntil;
        }

        $firstCapturedAt = Activity::query()->min('captured_at');

        return $firstCapturedAt === null ? null : ActivitySlot::slotStart(CarbonImmutable::parse($firstCapturedAt, 'UTC'));
    }
}
