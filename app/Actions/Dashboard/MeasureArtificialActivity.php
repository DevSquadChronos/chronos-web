<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\Enums\SuspiciousActivityPattern;
use App\Models\SuspiciousActivityOccurrence;

/**
 * Artificial activity as a share of tracked time. The desktop app reports one trigger per window of input it judged
 * artificial (`window_seconds`, 60 today, windows never overlap), so artificial activity time is the sum of those
 * windows over the triggers that occurred inside the period, capped at each person's tracked time so no share goes
 * above 100%. A `duration_seconds` is read when there is no window; a trigger with neither adds nothing. Lists every person in scope with at
 * least one trigger in the period.
 *
 * A trigger carries no project, so the tracked time is each person's whole tracked time, never narrowed to a
 * project manager's projects, and leaves time off out: both sides then measure the same working time.
 */
class MeasureArtificialActivity
{
    public function __construct(private readonly MeasureTrackedTime $measureTrackedTime) {}

    /**
     * @return array{percent: float, people: array<int, float>}
     */
    public function handle(CompanyDashboardQueryDTO $query): array
    {
        $artificialSeconds = [];

        // Details are encrypted, so the reported durations are summed here rather than in SQL.
        SuspiciousActivityOccurrence::query()
            ->whereIn('user_id', $query->userIds)
            ->where('pattern', SuspiciousActivityPattern::ArtificialActivity)
            ->where('occurred_at', '>=', $query->window->from)
            ->where('occurred_at', '<', $query->window->to)
            ->select(['id', 'user_id', 'details'])
            ->lazyById()
            ->each(function (SuspiciousActivityOccurrence $trigger) use (&$artificialSeconds): void {
                $artificialSeconds[$trigger->user_id] = ($artificialSeconds[$trigger->user_id] ?? 0) + (int) ($trigger->details['window_seconds'] ?? $trigger->details['duration_seconds'] ?? 0);
            });

        $trackedTime   = $this->measureTrackedTime->perPerson($query->userIds, $query->window, withPto: false, withActivity: false);
        $people        = [];
        $cappedSeconds = 0;

        foreach ($artificialSeconds as $userId => $seconds) {
            $tracked = $trackedTime[$userId]['trackedSeconds'] ?? 0;
            $capped  = min($seconds, $tracked);

            $cappedSeconds += $capped;
            $people[$userId] = $this->percent($capped, $tracked);
        }

        return [
            'percent' => $this->percent($cappedSeconds, array_sum(array_column($trackedTime, 'trackedSeconds'))),
            'people'  => $people,
        ];
    }

    private function percent(int $seconds, int $trackedSeconds): float
    {
        return $trackedSeconds === 0 ? 0.0 : round($seconds / $trackedSeconds * 100, 1);
    }
}
