<?php

declare(strict_types = 1);

namespace App\Actions\Reports\ActivityBaseline;

use App\DTO\Reports\ActivityBaseline\ActivityBlockDTO;
use App\Models\Activity;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Aggregates the per-minute activity rows of some people: into fixed 10-minute blocks for the period, or into local days for the usual level.
 */
class MeasureActivityBlocks
{
    public const int BLOCK_MINUTES = 10;

    private const string EPOCH = '2000-01-01 00:00:00';

    /**
     * A minute's activity: a 10-second sample with mouse or keyboard input is active, so the active share is the higher of the two (DTT-227).
     */
    private const string MINUTE_ACTIVITY = 'GREATEST(activities.mouse_activity_percent, activities.keyboard_activity_percent)';

    /**
     * @param array<int, string> $timezones person id => timezone used for the block's local date and time
     * @param ?array<int, int> $projectIds
     *
     * @return array<int, list<ActivityBlockDTO>> person id => blocks ordered by start
     */
    public function handle(array $timezones, CarbonImmutable $from, CarbonImmutable $to, ?array $projectIds): array
    {
        $query = $this->activities($timezones, $from, $to, $projectIds);

        if (!$query instanceof QueryBuilder) {
            return [];
        }

        // ponytail: blocks are aligned to UTC 10-minute marks, so for timezones with a non-10-minute offset (e.g. +05:45) they start at :05/:15 local; compute buckets per offset if that matters.
        $rows = $query
            ->selectRaw('sessions.user_id as user_id')
            ->selectRaw('FLOOR(TIMESTAMPDIFF(MINUTE, ?, activities.captured_at) / ' . self::BLOCK_MINUTES . ') as bucket', [self::EPOCH])
            ->selectRaw('SUM(' . self::MINUTE_ACTIVITY . ') as activity_sum')
            ->selectRaw('COUNT(*) as minutes')
            ->groupBy('sessions.user_id', 'bucket')
            ->orderBy('sessions.user_id')
            ->orderBy('bucket')
            ->cursor();

        $epoch  = CarbonImmutable::parse(self::EPOCH, 'UTC');
        $blocks = [];

        foreach ($rows as $row) {
            $userId = (int) $row->user_id;
            $bucket = (int) $row->bucket;
            $start  = $epoch->addMinutes($bucket * self::BLOCK_MINUTES)->setTimezone($timezones[$userId]);

            $blocks[$userId][] = new ActivityBlockDTO(
                userId: $userId,
                bucket: $bucket,
                date: $start->toDateString(),
                start: $start->format('H:i'),
                // The end keeps the start's UTC offset, so a block never ends "before" it starts when the clocks change.
                end: $start->setTimezone($start->format('P'))->addMinutes(self::BLOCK_MINUTES)->format('H:i'),
                activitySum: (int) $row->activity_sum,
                minutes: (int) $row->minutes,
            );
        }

        return $blocks;
    }

    /**
     * Totals per person and local day, for people who share one timezone.
     *
     * @param array<int, string> $timezones person id => $timezone
     * @param ?array<int, int> $projectIds
     *
     * @return list<array{userId: int, day: string, activitySum: int, minutes: int}>
     */
    public function dailyTotals(array $timezones, string $timezone, CarbonImmutable $from, CarbonImmutable $to, ?array $projectIds): array
    {
        $query = $this->activities($timezones, $from, $to, $projectIds);

        if (!$query instanceof QueryBuilder) {
            return [];
        }

        $rows = $query
            ->selectRaw('sessions.user_id as user_id')
            ->selectRaw(
                'DATE(DATE_ADD(activities.captured_at, INTERVAL (CASE WHEN activities.captured_at < ? THEN ? WHEN activities.captured_at < ? THEN ? WHEN activities.captured_at < ? THEN ? ELSE ? END) MINUTE)) as day',
                $this->utcOffsetBindings($timezone, $from, $to),
            )
            ->selectRaw('SUM(' . self::MINUTE_ACTIVITY . ') as activity_sum')
            ->selectRaw('COUNT(*) as minutes')
            ->groupBy('sessions.user_id', 'day')
            ->get();

        return array_values($rows->map(fn(object $row): array => [
            'userId'      => (int) $row->user_id,
            'day'         => (string) $row->day,
            'activitySum' => (int) $row->activity_sum,
            'minutes'     => (int) $row->minutes,
        ])->all());
    }

    /**
     * The activity rows of these people between two UTC instants, joined to their sessions; null when nothing can match.
     *
     * @param array<int, string> $timezones
     * @param ?array<int, int> $projectIds
     */
    private function activities(array $timezones, CarbonImmutable $from, CarbonImmutable $to, ?array $projectIds): ?QueryBuilder
    {
        if ($timezones === [] || $projectIds === []) {
            return null;
        }

        $format   = new Activity()->getDateFormat();
        $sessions = TrackingSession::query()
            ->select('id', 'user_id')
            ->whereIn('user_id', array_keys($timezones))
            ->when($projectIds !== null, fn(Builder $query) => $query->whereIn('task_id', Task::query()->whereIn('project_id', $projectIds ?? [])->select('id')));

        // Only minutes still inside tracked time count: what the member discarded at the idle prompt keeps its activity rows (same rule as DTT-227).
        $withinTrackedTime = TimeEntry::query()
            ->whereColumn('time_entries.user_id', 'sessions.user_id')
            ->whereColumn('time_entries.started_at', '<=', 'activities.captured_at')
            ->where(fn(Builder $query) => $query
                ->whereNull('time_entries.ended_at')
                ->orWhereColumn('time_entries.ended_at', '>', 'activities.captured_at'))
            ->when($projectIds !== null, fn(Builder $query) => $query->whereIn('time_entries.project_id', $projectIds ?? []));

        return Activity::query()
            ->joinSub($sessions, 'sessions', 'sessions.id', '=', 'activities.tracking_session_id')
            ->where('activities.captured_at', '>=', $from->format($format))
            ->where('activities.captured_at', '<', $to->format($format))
            ->whereExists($withinTrackedTime)
            ->toBase();
    }

    /**
     * Bindings for the day query's CASE: the timezone's UTC offset in minutes, switching at each daylight saving change inside the range.
     *
     * @return list<int|string> three (switch instant, offset) pairs, then the last offset
     */
    private function utcOffsetBindings(string $timezone, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $transitions = new DateTimeZone($timezone)->getTransitions($from->getTimestamp(), $to->getTimestamp())
            ?: [['ts' => $from->getTimestamp(), 'offset' => $from->setTimezone($timezone)->getOffset()]];

        // ponytail: the CASE has room for 3 clock changes inside the 8 weeks (real zones have at most 2, e.g. Morocco around Ramadan); later ones keep the third offset.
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
