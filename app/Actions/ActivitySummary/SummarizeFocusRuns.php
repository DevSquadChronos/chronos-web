<?php

declare(strict_types = 1);

namespace App\Actions\ActivitySummary;

use App\Models\ActivityFocusRun;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SummarizeFocusRuns
{
    public function __construct(private readonly MeasureFocusRuns $measureFocusRuns) {}

    /** @param array<int, int> $userIds */
    public function handle(Organization $organization, array $userIds, CarbonImmutable $from, CarbonImmutable $to): void
    {
        if ($userIds === [] || $from->greaterThanOrEqualTo($to)) {
            return;
        }

        $userIds = array_values($userIds);
        $from    = $from->subHours(MeasureFocusRuns::MAX_RUN_HOURS);
        $to      = $to->addHours(MeasureFocusRuns::MAX_RUN_HOURS);
        $format  = new ActivityFocusRun()->getDateFormat();

        Cache::lock("activity-summary:{$organization->id}", SummarizeActivitySlots::LOCK_SECONDS)->block(SummarizeActivitySlots::LOCK_WAIT_SECONDS, function () use ($organization, $userIds, $from, $to, $format): void {
            SummarizeActivitySlots::transaction(function () use ($organization, $userIds, $from, $to, $format): void {
                ActivityFocusRun::query()
                    ->where('organization_id', $organization->id)
                    ->whereIn('user_id', $userIds)
                    ->where('started_at', '>=', $from->format($format))
                    ->where('started_at', '<', $to->format($format))
                    ->delete();

                DB::table('activity_focus_runs')->insertUsing(
                    ['organization_id', 'user_id', 'started_at', 'seconds'],
                    DB::query()
                        ->fromSub($this->measureFocusRuns->handle($userIds, $from, $to), 'measured')
                        ->selectRaw('? as organization_id, user_id, started_at, seconds', [$organization->id]),
                );
            });
        });
    }
}
