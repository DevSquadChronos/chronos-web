<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\GoogleCalendar\ListGoogleCalendarEvents;
use App\Http\Requests\Api\ListCalendarEventsRequest;
use App\Http\Resources\Api\CalendarEventResource;
use App\Models\User;
use App\Services\GoogleCalendar\Exceptions\GoogleCalendarAccessRevoked;
use App\Services\GoogleCalendar\Exceptions\GoogleCalendarConnectionFailed;
use Illuminate\Http\JsonResponse;

class CalendarEventsController
{
    private const array NOT_CONNECTED = ['connected' => false, 'account' => null, 'events' => []];

    public function __invoke(ListCalendarEventsRequest $request, ListGoogleCalendarEvents $listEvents): JsonResponse
    {
        /** @var User $user */
        $user       = $request->user();
        $connection = $user->googleCalendarConnection;

        if ($connection === null) {
            return response()->json(self::NOT_CONNECTED);
        }

        $window = $request->window();

        try {
            $events = $listEvents->handle($connection, $window['from'], $window['to']);
        } catch (GoogleCalendarAccessRevoked) {
            return response()->json(self::NOT_CONNECTED);
        } catch (GoogleCalendarConnectionFailed $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }

        return response()->json([
            'connected' => true,
            'account'   => $connection->google_email,
            'events'    => CalendarEventResource::collection($events)->resolve($request),
        ]);
    }
}
