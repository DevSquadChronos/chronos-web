<?php

declare(strict_types = 1);

namespace App\Actions\Reports\ActivityBaseline;

use App\DTO\Reports\ActivityBaseline\ActivityBlockDTO;
use App\Models\Activity;
use App\Models\Task;
use App\Models\TrackingSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Groups the per-minute activity rows of some people into fixed 10-minute blocks.
 */
class MeasureActivityBlocks
{
    public const int BLOCK_MINUTES = 10;

    private const string EPOCH = '2000-01-01 00:00:00';

    /**
     * @param array<int, string> $timezones person id => timezone used for the block's local date and time
     * @param ?array<int, int> $projectIds
     *
     * @return list<ActivityBlockDTO> ordered by person, date and start
     */
    public function handle(array $timezones, CarbonImmutable $from, CarbonImmutable $to, ?array $projectIds): array
    {
        if ($timezones === [] || $projectIds === []) {
            return [];
        }

        $format   = new Activity()->getDateFormat();
        $sessions = TrackingSession::query()
            ->select('id', 'user_id')
            ->whereIn('user_id', array_keys($timezones))
            ->when($projectIds !== null, fn(Builder $query) => $query->whereIn('task_id', Task::query()->whereIn('project_id', $projectIds ?? [])->select('id')));

        // ponytail: blocks are aligned to UTC 10-minute marks, so for timezones with a non-10-minute offset (e.g. +05:45) they start at :05/:15 local; compute buckets per offset if that matters.
        $rows = Activity::query()
            ->joinSub($sessions, 'sessions', 'sessions.id', '=', 'activities.tracking_session_id')
            ->where('activities.captured_at', '>=', $from->format($format))
            ->where('activities.captured_at', '<', $to->format($format))
            ->toBase()
            ->selectRaw('sessions.user_id as user_id')
            ->selectRaw('FLOOR(TIMESTAMPDIFF(MINUTE, ?, activities.captured_at) / ' . self::BLOCK_MINUTES . ') as bucket', [self::EPOCH])
            ->selectRaw('SUM(ROUND((activities.keyboard_activity_percent + activities.mouse_activity_percent) / 2)) as activity_sum')
            ->selectRaw('COUNT(*) as minutes')
            ->groupBy('sessions.user_id', 'bucket')
            ->orderBy('sessions.user_id')
            ->orderBy('bucket')
            ->get();

        $epoch = CarbonImmutable::parse(self::EPOCH, 'UTC');

        return array_values($rows->map(function (object $row) use ($epoch, $timezones): ActivityBlockDTO {
            $userId = (int) $row->user_id;
            $start  = $epoch->addMinutes((int) $row->bucket * self::BLOCK_MINUTES)->setTimezone($timezones[$userId]);

            return new ActivityBlockDTO(
                userId: $userId,
                date: $start->toDateString(),
                start: $start->format('H:i'),
                end: $start->addMinutes(self::BLOCK_MINUTES)->format('H:i'),
                activitySum: (int) $row->activity_sum,
                minutes: (int) $row->minutes,
            );
        })->all());
    }
}
