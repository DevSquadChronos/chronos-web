<?php

declare(strict_types = 1);

namespace App\Actions\Reports\ActivityBaseline;

use App\DTO\Reports\ActivityBaseline\ActivityBlockDTO;
use App\DTO\Reports\ActivityBaseline\FlaggedPeriodDTO;
use App\DTO\Reports\ActivityBaseline\UsualLevelDTO;

/**
 * Joins adjacent blocks outside the person's normal range into flagged periods of at least MIN_PERIOD_MINUTES.
 */
class DetectFlaggedPeriods
{
    /**
     * Two 10-minute blocks. A dip that fills a single block (reading, a short call) still counts toward activity but is not
     * flagged. 20 minutes sits just above the longest idle reminder the desktop app offers (15 minutes); the Hubstaff equivalent uses 30.
     */
    public const int MIN_PERIOD_MINUTES = 20;

    /**
     * @param list<ActivityBlockDTO> $blocks one person's blocks, ordered by date and start
     *
     * @return list<FlaggedPeriodDTO>
     */
    public function handle(array $blocks, UsualLevelDTO $usual): array
    {
        $low  = $usual->low();
        $high = $usual->high();

        if ($low === null || $high === null) {
            return [];
        }

        $periods = [];
        $run     = [];

        foreach ($blocks as $block) {
            $direction = $this->direction($block->activity(), $low, $high);
            $last      = $run === [] ? null : array_last($run);

            if ($last !== null && ($direction === null || $direction !== $this->direction($last->activity(), $low, $high) || $last->bucket + 1 !== $block->bucket || $last->date !== $block->date || $last->end !== $block->start)) {
                $periods[] = $this->period($run, $low, $high);
                $run       = [];
            }

            if ($direction !== null) {
                $run[] = $block;
            }
        }

        if ($run !== []) {
            $periods[] = $this->period($run, $low, $high);
        }

        return array_values(array_filter($periods));
    }

    /** @return 'below'|'above'|null */
    private function direction(int $activity, int $low, int $high): ?string
    {
        return match (true) {
            $activity < $low  => 'below',
            $activity > $high => 'above',
            default           => null,
        };
    }

    /** @param non-empty-list<ActivityBlockDTO> $run */
    private function period(array $run, int $low, int $high): ?FlaggedPeriodDTO
    {
        if (count($run) * MeasureActivityBlocks::BLOCK_MINUTES < self::MIN_PERIOD_MINUTES) {
            return null;
        }

        $first   = $run[0];
        $last    = array_last($run);
        $minutes = array_sum(array_map(fn(ActivityBlockDTO $block) => $block->minutes, $run));

        return new FlaggedPeriodDTO(
            date: $first->date,
            start: $first->start,
            end: $last->end,
            activity: (int) round(array_sum(array_map(fn(ActivityBlockDTO $block) => $block->activitySum, $run)) / $minutes),
            direction: $this->direction($first->activity(), $low, $high) ?? 'below',
        );
    }
}
