<?php

declare(strict_types = 1);

namespace App\Actions\Reports\ActivityBaseline;

use App\DTO\Reports\ActivityBaseline\ActivityBlockDTO;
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
        $levels = [];

        foreach ($this->byTimezone($timezones) as $timezone => $group) {
            $to     = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $periodStartDate . ' 00:00:00', $timezone);
            $blocks = $this->measureActivityBlocks->handle($group, $to->subDays(self::BASELINE_DAYS)->utc(), $to->utc(), $projectIds);

            foreach (array_keys($group) as $userId) {
                $levels[$userId] = $this->level($userId, array_filter($blocks, fn(ActivityBlockDTO $block) => $block->userId === $userId));
            }
        }

        return $levels;
    }

    /** @param array<int, ActivityBlockDTO> $blocks */
    private function level(int $userId, array $blocks): UsualLevelDTO
    {
        $minutes     = array_sum(array_map(fn(ActivityBlockDTO $block) => $block->minutes, $blocks));
        $trackedDays = count(array_unique(array_map(fn(ActivityBlockDTO $block) => $block->date, $blocks)));
        $usual       = $minutes > 0 && $trackedDays >= self::MIN_TRACKED_DAYS
            ? (int) round(array_sum(array_map(fn(ActivityBlockDTO $block) => $block->activitySum, $blocks)) / $minutes)
            : null;

        return new UsualLevelDTO(userId: $userId, usual: $usual, trackedDays: $trackedDays);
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
