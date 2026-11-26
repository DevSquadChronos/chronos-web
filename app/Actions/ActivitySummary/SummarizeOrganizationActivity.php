<?php

declare(strict_types = 1);

namespace App\Actions\ActivitySummary;

use App\Models\Organization;
use App\Models\TrackingSession;
use Carbon\CarbonImmutable;

class SummarizeOrganizationActivity
{
    public function __construct(
        private readonly SummarizeActivitySlots $summarizeActivitySlots,
        private readonly SummarizeFocusRuns $summarizeFocusRuns,
    ) {}

    public function handle(Organization $organization, CarbonImmutable $from, CarbonImmutable $to, bool $advanceWatermark): void
    {
        /** @var list<int> $userIds */
        $userIds = TrackingSession::query()->distinct()->pluck('user_id')->map(fn(mixed $id) => (int) $id)->all();

        $this->summarizeActivitySlots->handle($organization, $userIds, $from, $to);
        $this->summarizeFocusRuns->handle($organization, $userIds, $from, $to);

        if (!$advanceWatermark) {
            return;
        }

        $current = $organization->fresh()?->activity_summarized_until;

        if ($current === null || $current->lessThan($to)) {
            $organization->forceFill(['activity_summarized_until' => $to])->save();
        }
    }
}
