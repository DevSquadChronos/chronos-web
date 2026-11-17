<?php

declare(strict_types = 1);

namespace App\Actions\ActivitySummary;

use App\Actions\Dashboard\MeasureTrackedTime;
use App\Models\Activity;
use App\Models\TrackingSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class MeasureFocusRuns
{
    public const int MAX_GAP_SECONDS = 90;

    public const int MAX_RUN_HOURS = 12;

    /**
     * @param list<int> $userIds
     * @return Builder rows of `user_id`, `started_at`, `seconds` for the runs that started in [$from, $to)
     */
    public function handle(array $userIds, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        $format   = new Activity()->getDateFormat();
        $sessions = TrackingSession::query()->select('id', 'user_id')->whereIn('user_id', $userIds);

        $samples = Activity::query()
            ->joinSub($sessions, 'sessions', 'sessions.id', '=', 'activities.tracking_session_id')
            ->where('activities.captured_at', '>=', $from->subHours(self::MAX_RUN_HOURS)->format($format))
            ->where('activities.captured_at', '<', $to->addHours(self::MAX_RUN_HOURS)->format($format))
            ->toBase()
            ->select('sessions.user_id', 'activities.tracking_session_id', 'activities.captured_at')
            ->selectRaw('GREATEST(activities.mouse_activity_percent, activities.keyboard_activity_percent) > 0 as is_active')
            ->selectRaw('LAG(activities.captured_at) OVER (PARTITION BY activities.tracking_session_id ORDER BY activities.captured_at) as previous_at')
            ->selectRaw('LAG(GREATEST(activities.mouse_activity_percent, activities.keyboard_activity_percent) > 0) OVER (PARTITION BY activities.tracking_session_id ORDER BY activities.captured_at) as previous_active');

        $grouped = DB::query()
            ->fromSub($samples, 'samples')
            ->select('user_id', 'tracking_session_id', 'captured_at', 'is_active')
            ->selectRaw(
                'SUM(CASE WHEN previous_at IS NULL OR previous_active = 0 OR TIMESTAMPDIFF(SECOND, previous_at, captured_at) > ? THEN 1 ELSE 0 END) OVER (PARTITION BY tracking_session_id ORDER BY captured_at) as run',
                [self::MAX_GAP_SECONDS],
            );

        $runs = DB::query()
            ->fromSub($grouped, 'grouped')
            ->where('is_active', 1)
            ->groupBy('user_id', 'tracking_session_id', 'run')
            ->select('user_id')
            ->selectRaw('MIN(captured_at) as started_at')
            ->selectRaw('COUNT(*) * ? as seconds', [MeasureTrackedTime::ACTIVITY_SAMPLE_SECONDS]);

        return DB::query()
            ->fromSub($runs, 'runs')
            ->select('user_id', 'started_at', 'seconds')
            ->where('started_at', '>=', $from->format($format))
            ->where('started_at', '<', $to->format($format));
    }
}
