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
use Illuminate\Database\Query\JoinClause;

class MeasureActivityBlocks
{
    public const int BLOCK_MINUTES = 10;

    private const string EPOCH = '2000-01-01 00:00:00';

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

    /**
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

        $entries = TimeEntry::query()
            ->select('user_id', 'started_at', 'ended_at')
            ->whereIn('user_id', array_keys($timezones))
            ->overlapping($from, $to)
            ->when($projectIds !== null, fn(Builder $query) => $query->whereIn('project_id', $projectIds ?? []));

        return Activity::query()
            ->joinSub($sessions, 'sessions', 'sessions.id', '=', 'activities.tracking_session_id')
            ->joinSub($entries, 'entries', fn(JoinClause $join) => $join
                ->on('entries.user_id', '=', 'sessions.user_id')
                ->on('entries.started_at', '<=', 'activities.captured_at')
                ->where(fn(JoinClause $query) => $query
                    ->whereNull('entries.ended_at')
                    ->orWhereColumn('entries.ended_at', '>', 'activities.captured_at')))
            ->where('activities.captured_at', '>=', $from->format($format))
            ->where('activities.captured_at', '<', $to->format($format))
            ->toBase();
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
