<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\Actions\GoogleCalendar\ListGoogleCalendarEvents;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Models\GoogleCalendarConnection;
use App\Services\GoogleCalendar\Data\GoogleCalendarEvent;
use App\Services\GoogleCalendar\Exceptions\GoogleCalendarConnectionFailed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Data seam for the "Time in meetings" table, backed by the people's connected Google Calendar.
 *
 * - every given user id is a key of the result: seconds for people whose calendar could be read (0 when
 *   they had no meetings), `null` for people without usable calendar data (not connected, access revoked
 *   or Google unreachable);
 * - only timed events that have a call link count, clipped to the window, overlapping events count once;
 * - only the given people are read, and only durations leave this class, never titles or links;
 * - the result is `null` when nobody given has calendar data.
 */
class MeasureMeetingTime
{
    private const int CACHE_TTL_SECONDS = 900;

    public function __construct(private readonly ListGoogleCalendarEvents $listGoogleCalendarEvents) {}

    /**
     * @param array<int, int> $userIds
     * @return ?array<int, ?int>
     */
    public function handle(array $userIds, DashboardWindowDTO $window): ?array
    {
        $connections = GoogleCalendarConnection::query()
            ->whereIn('user_id', $userIds)
            ->get()
            ->keyBy('user_id');

        $secondsByUser = [];

        foreach ($userIds as $userId) {
            $connection = $connections->get($userId);

            $secondsByUser[$userId] = $connection instanceof GoogleCalendarConnection
                ? $this->secondsFor($connection, $window)
                : null;
        }

        return array_filter($secondsByUser, fn(?int $seconds): bool => !is_null($seconds)) === [] ? null : $secondsByUser;
    }

    private function secondsFor(GoogleCalendarConnection $connection, DashboardWindowDTO $window): ?int
    {
        $cacheKey = sprintf('reports:meeting-seconds:%d:%d:%d', $connection->user_id, $window->from->getTimestamp(), $window->to->getTimestamp());
        $cached   = Cache::get($cacheKey);

        if (is_numeric($cached)) {
            return (int) $cached;
        }

        try {
            $events = $this->listGoogleCalendarEvents->handle($connection, $window->from, $window->to);
        } catch (GoogleCalendarConnectionFailed $exception) {
            Log::warning('Meeting time unavailable for a person', ['user_id' => $connection->user_id, 'reason' => $exception::class]);

            return null;
        }

        $seconds = $this->mergedSeconds($events, $window);

        Cache::put($cacheKey, $seconds, self::CACHE_TTL_SECONDS);

        return $seconds;
    }

    /** @param list<GoogleCalendarEvent> $events */
    private function mergedSeconds(array $events, DashboardWindowDTO $window): int
    {
        $intervals = [];

        foreach ($events as $event) {
            if ($event->allDay || !$event->hasCallLink) {
                continue;
            }

            $start = max($event->startsAt->getTimestamp(), $window->from->getTimestamp());
            $end   = min($event->endsAt->getTimestamp(), $window->to->getTimestamp());

            if ($end > $start) {
                $intervals[] = [$start, $end];
            }
        }

        usort($intervals, fn(array $firstInterval, array $secondInterval): int => $firstInterval[0] <=> $secondInterval[0]);

        $seconds   = 0;
        $coveredTo = null;

        foreach ($intervals as [$start, $end]) {
            $from = is_null($coveredTo) ? $start : max($start, $coveredTo);
            $seconds += max(0, $end - $from);
            $coveredTo = max($coveredTo ?? $end, $end);
        }

        return $seconds;
    }
}
