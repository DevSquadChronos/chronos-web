<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Enums\TrackingSessionStatus;
use App\Models\Activity;
use App\Models\TrackingSession;

class ResolveWorkingNow
{
    public const int LIVE_WINDOW_MINUTES = 5;

    /**
     * @param array<int, int> $userIds
     * @param ?array<int, int> $projectIds
     *
     * @return array<int, int>
     */
    public function handle(array $userIds, ?array $projectIds = null): array
    {
        $since = now()->subMinutes(self::LIVE_WINDOW_MINUTES);

        $running = TrackingSession::query()
            ->forPeopleOnProjects($userIds, $projectIds)
            ->where('status', TrackingSessionStatus::Running)
            ->get(['id', 'user_id', 'updated_at']);

        if ($running->isEmpty()) {
            return [];
        }

        $recentlyActive = array_flip(Activity::query()
            ->whereIn('tracking_session_id', $running->modelKeys())
            ->where('captured_at', '>=', $since->format(new Activity()->getDateFormat()))
            ->distinct()
            ->pluck('tracking_session_id')
            ->all());

        return $running
            ->filter(fn(TrackingSession $session) => $session->updated_at?->gte($since) || isset($recentlyActive[$session->id]))
            ->pluck('user_id')
            ->unique()
            ->values()
            ->all();
    }
}
