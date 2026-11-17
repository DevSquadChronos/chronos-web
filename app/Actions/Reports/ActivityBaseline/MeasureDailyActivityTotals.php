<?php

declare(strict_types = 1);

namespace App\Actions\Reports\ActivityBaseline;

use App\Actions\ActivitySummary\ReadActivitySlots;
use App\Models\ActivitySlot;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class MeasureDailyActivityTotals
{
    public function __construct(private readonly ReadActivitySlots $readActivitySlots) {}

    /**
     * @param array<int, string> $timezones person id => timezone
     * @param string $timezone the timezone every person in `$timezones` shares, used for the local day
     * @param ?array<int, int> $projectIds
     *
     * @return list<array{userId: int, day: string, activitySum: int, minutes: int}>
     */
    public function handle(array $timezones, string $timezone, CarbonImmutable $from, CarbonImmutable $to, ?array $projectIds): array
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
                ->selectRaw(
                    'DATE(DATE_ADD(slot_start, INTERVAL (CASE WHEN slot_start < ? THEN ? WHEN slot_start < ? THEN ? WHEN slot_start < ? THEN ? ELSE ? END) MINUTE)) as day',
                    $this->utcOffsetBindings($timezone, $from, $to),
                )
                ->selectRaw('SUM(activity_sum) as activity_sum, SUM(samples) as minutes')
                ->groupBy('user_id', 'day'),
            byHour: $this->offsetsAreWholeHours($timezone, $from, $to),
        );

        $rows = DB::query()
            ->fromSub($parts, 'parts')
            ->selectRaw('user_id, day, SUM(activity_sum) as activity_sum, SUM(minutes) as minutes')
            ->groupBy('user_id', 'day')
            ->get();

        return array_values($rows->map(fn(object $row): array => [
            'userId'      => (int) $row->user_id,
            'day'         => (string) $row->day,
            'activitySum' => (int) $row->activity_sum,
            'minutes'     => (int) $row->minutes,
        ])->all());
    }

    private function offsetsAreWholeHours(string $timezone, CarbonImmutable $from, CarbonImmutable $to): bool
    {
        $transitions = new DateTimeZone($timezone)->getTransitions($from->getTimestamp(), $to->getTimestamp()) ?: [];

        return collect($transitions)->every(fn(array $transition) => $transition['offset'] % 3600 === 0)
            && $from->setTimezone($timezone)->getOffset() % 3600 === 0;
    }

    /** @return list<int|string> three (switch instant, offset) pairs, then the last offset */
    private function utcOffsetBindings(string $timezone, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $transitions = new DateTimeZone($timezone)->getTransitions($from->getTimestamp(), $to->getTimestamp())
            ?: [['ts' => $from->getTimestamp(), 'offset' => $from->setTimezone($timezone)->getOffset()]];

        $segments = array_slice($transitions, 0, 4);
        $bindings = [];

        foreach ([1, 2, 3] as $next) {
            $bindings[] = isset($segments[$next]) ? CarbonImmutable::createFromTimestampUTC((int) $segments[$next]['ts'])->format('Y-m-d H:i:s') : $to->format('Y-m-d H:i:s');
            $bindings[] = intdiv((int) ($segments[$next - 1] ?? array_last($segments))['offset'], 60);
        }

        $bindings[] = intdiv((int) array_last($segments)['offset'], 60);

        return $bindings;
    }
}
