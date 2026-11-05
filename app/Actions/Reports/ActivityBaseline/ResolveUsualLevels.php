<?php

declare(strict_types = 1);

namespace App\Actions\Reports\ActivityBaseline;

use App\DTO\Reports\ActivityBaseline\UsualLevelDTO;
use Carbon\CarbonImmutable;

/**
 * Each person's usual level: their average activity over the 8 weeks before the period starts, the period itself left out.
 */
class ResolveUsualLevels
{
    public const int BASELINE_DAYS = 56;

    public const int MIN_TRACKED_DAYS = 10;

    public function __construct(private readonly MeasureActivityBlocks $measureActivityBlocks) {}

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

        foreach ($this->byTimezone($timezones) as $timezone => $group) {
            $to = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $periodStartDate . ' 00:00:00', $timezone);

            foreach ($this->measureActivityBlocks->dailyTotals($group, $timezone, $to->subDays(self::BASELINE_DAYS)->utc(), $to->utc(), $projectIds) as $day) {
                $sums[$day['userId']] += $day['activitySum'];
                $minutes[$day['userId']] += $day['minutes'];
                $days[$day['userId']]++;
            }
        }

        $levels = [];

        foreach ($sums as $userId => $sum) {
            $levels[$userId] = new UsualLevelDTO(
                userId: $userId,
                usual: $minutes[$userId] > 0 && $days[$userId] >= self::MIN_TRACKED_DAYS ? (int) round($sum / $minutes[$userId]) : null,
                trackedDays: $days[$userId],
            );
        }

        return $levels;
    }

    /**
     * @param array<int, string> $timezones
     * @return array<string, array<int, string>>
     */
    private function byTimezone(array $timezones): array
    {
        $groups = [];

        foreach ($timezones as $userId => $timezone) {
            $groups[$timezone][$userId] = $timezone;
        }

        return $groups;
    }
}
