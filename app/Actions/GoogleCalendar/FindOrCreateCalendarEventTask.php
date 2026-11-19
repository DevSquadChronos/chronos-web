<?php

declare(strict_types = 1);

namespace App\Actions\GoogleCalendar;

use App\Models\GoogleCalendarConnection;
use App\Models\Project;
use App\Models\Task;
use App\Services\GoogleCalendar\Exceptions\GoogleCalendarConnectionFailed;
use App\Services\GoogleCalendar\GoogleCalendarService;

class FindOrCreateCalendarEventTask
{
    private const int MAX_TITLE_LENGTH = 255;

    public function __construct(private readonly CallGoogleCalendar $callGoogleCalendar) {}

    /** @throws GoogleCalendarConnectionFailed */
    public function handle(GoogleCalendarConnection $connection, string $eventId): ?Task
    {
        $event = $this->callGoogleCalendar->handle(
            $connection,
            fn(GoogleCalendarService $googleCalendar, string $accessToken) => $googleCalendar->findEvent($accessToken, $eventId),
        );

        if ($event === null) {
            return null;
        }

        $project = Project::query()->firstOrCreate(['is_calendar' => true], ['name' => Project::CALENDAR_NAME]);

        return Task::query()->firstOrCreate(
            ['user_id' => $connection->user_id, 'calendar_event_id' => $event->id],
            ['project_id' => $project->id, 'title' => mb_substr($event->name, 0, self::MAX_TITLE_LENGTH)],
        );
    }
}
