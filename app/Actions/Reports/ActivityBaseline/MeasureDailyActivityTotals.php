<?php

declare(strict_types = 1);

namespace App\Actions\Reports\ActivityBaseline;

use App\Models\Activity;
use Carbon\CarbonImmutable;
use DateTimeZone;

class MeasureDailyActivityTotals
{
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

        $rows = Activity::query()
            ->insideTrackedTime(array_keys($timezones), $from, $to, $projectIds)
            ->selectRaw('sessions.user_id as user_id')
            ->selectRaw(
                'DATE(DATE_ADD(activities.captured_at, INTERVAL (CASE WHEN activities.captured_at < ? THEN ? WHEN activities.captured_at < ? THEN ? WHEN activities.captured_at < ? THEN ? ELSE ? END) MINUTE)) as day',
                $this->utcOffsetBindings($timezone, $from, $to),
            )
            ->selectActivityTotals()
            ->groupBy('sessions.user_id', 'day')
            ->toBase()
            ->get();

        return array_values($rows->map(fn(object $row): array => [
            'userId'      => (int) $row->user_id,
            'day'         => (string) $row->day,
            'activitySum' => (int) $row->activity_sum,
            'minutes'     => (int) $row->minutes,
        ])->all());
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
