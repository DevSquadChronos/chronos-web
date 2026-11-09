<?php

declare(strict_types = 1);

namespace App\Actions\Reports\ActivityBaseline;

use App\DTO\Reports\ActivityBaseline\ActivityBlockDTO;
use App\Models\Activity;
use Carbon\CarbonImmutable;

class MeasureActivityBlocks
{
    public const int BLOCK_MINUTES = 10;

    private const string EPOCH = '2000-01-01 00:00:00';

    /**
     * @param array<int, string> $timezones person id => timezone used for the block's local date and time
     * @param ?array<int, int> $projectIds
     *
     * @return array<int, list<ActivityBlockDTO>> person id => blocks ordered by start
     */
    public function handle(array $timezones, CarbonImmutable $from, CarbonImmutable $to, ?array $projectIds): array
    {
        if ($timezones === [] || $projectIds === []) {
            return [];
        }

        $rows = Activity::query()
            ->insideTrackedTime(array_keys($timezones), $from, $to, $projectIds)
            ->selectRaw('sessions.user_id as user_id')
            ->selectRaw('FLOOR(TIMESTAMPDIFF(MINUTE, ?, activities.captured_at) / ' . self::BLOCK_MINUTES . ') as bucket', [self::EPOCH])
            ->selectActivityTotals()
            ->groupBy('sessions.user_id', 'bucket')
            ->orderBy('sessions.user_id')
            ->orderBy('bucket')
            ->toBase()
            ->cursor();

        $epoch  = CarbonImmutable::parse(self::EPOCH, 'UTC');
        $blocks = [];

        foreach ($rows as $row) {
            $userId = (int) $row->user_id;
            $bucket = (int) $row->bucket;
            $start  = $epoch->addMinutes($bucket * self::BLOCK_MINUTES)->setTimezone($timezones[$userId]);

            $blocks[$userId][] = new ActivityBlockDTO(
                bucket: $bucket,
                date: $start->toDateString(),
                start: $start->format('H:i'),
                // The end keeps the start's UTC offset, so a block never ends "before" it starts when the clocks change.
                end: $start->setTimezone($start->format('P'))->addMinutes(self::BLOCK_MINUTES)->format('H:i'),
                offset: $start->format('P'),
                activitySum: (int) $row->activity_sum,
                minutes: (int) $row->minutes,
            );
        }

        return $blocks;
    }
}
