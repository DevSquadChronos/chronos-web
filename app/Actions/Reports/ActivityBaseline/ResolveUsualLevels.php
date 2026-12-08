<?php

declare(strict_types = 1);

namespace App\Actions\Reports\ActivityBaseline;

use App\Actions\Reports\ResolveActivityBaseline;
use App\DTO\Reports\ActivityBaseline\UsualLevelDTO;
use Carbon\CarbonImmutable;

class ResolveUsualLevels
{
    public const int MIN_TRACKED_DAYS = 10;

    public function __construct(private readonly MeasureDailyActivityTotals $measureDailyActivityTotals) {}

    /**
     * @param array<int, string> $timezones person id => timezone
     * @param ?array<int, int> $projectIds
     *
     * @return array<int, UsualLevelDTO> keyed by person id
     */
    public function handle(array $timezones, string $periodStartDate, ?array $projectIds): array
    {
        $sums    = array_fill_keys(array_keys($timezones), 0);
        $minutes = $sums;
        $days    = $sums;

        foreach (collect($timezones)->groupBy(fn(string $timezone) => $timezone, preserveKeys: true) as $timezone => $group) {
            $to = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $periodStartDate . ' 00:00:00', $timezone);

            foreach ($this->measureDailyActivityTotals->handle($group->all(), $timezone, $to->subDays(ResolveActivityBaseline::BASELINE_DAYS)->utc(), $to->utc(), $projectIds) as $day) {
                $sums[$day['userId']] += $day['activitySum'];
                $minutes[$day['userId']] += $day['minutes'];
                $days[$day['userId']]++;
            }
        }

        $levels = [];

        foreach ($sums as $userId => $sum) {
            $levels[$userId] = new UsualLevelDTO($minutes[$userId] > 0 && $days[$userId] >= self::MIN_TRACKED_DAYS ? (int) round($sum / $minutes[$userId]) : null);
        }

        return $levels;
    }
}
