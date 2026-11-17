<?php

declare(strict_types = 1);

namespace App\Actions\Reports\ActivityBaseline;

use App\Actions\ActivitySummary\ReadActivitySlots;
use App\DTO\Reports\ActivityBaseline\ActivityBlockDTO;
use App\Models\ActivitySlot;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class MeasureActivityBlocks
{
    public const int BLOCK_MINUTES = 10;

    private const string EPOCH = '2000-01-01 00:00:00';

    public function __construct(private readonly ReadActivitySlots $readActivitySlots) {}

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

        /** @var Organization $organization */
        $organization = tenant();

        [$inProjects, $projectBindings] = ActivitySlot::inProjects('project_id', $projectIds);
        [$covered, $coveredBindings]    = ActivitySlot::coveredBy($projectIds);

        $parts = $this->readActivitySlots->handle(
            $organization,
            array_keys($timezones),
            $from,
            $to,
            fn(Builder $slots) => $slots
                ->whereRaw("in_timer_period = 1 AND {$inProjects} AND {$covered}", [...$projectBindings, ...$coveredBindings])
                ->selectRaw('user_id')
                ->selectRaw('FLOOR(TIMESTAMPDIFF(MINUTE, ?, slot_start) / ' . self::BLOCK_MINUTES . ') as bucket', [self::EPOCH])
                ->selectRaw('SUM(activity_sum) as activity_sum, SUM(samples) as minutes')
                ->groupBy('user_id', 'bucket'),
        );

        $rows = DB::query()
            ->fromSub($parts, 'parts')
            ->selectRaw('user_id, bucket, SUM(activity_sum) as activity_sum, SUM(minutes) as minutes')
            ->groupBy('user_id', 'bucket')
            ->orderBy('user_id')
            ->orderBy('bucket')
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
