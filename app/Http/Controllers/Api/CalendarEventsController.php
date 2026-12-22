<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\GoogleCalendar\CallGoogleCalendar;
use App\Http\Requests\Api\ListCalendarEventsRequest;
use App\Http\Resources\Api\CalendarEventResource;
use App\Models\GoogleCalendarConnection;
use App\Models\User;
use App\Services\GoogleCalendar\Exceptions\GoogleCalendarAccessRevoked;
use App\Services\GoogleCalendar\Exceptions\GoogleCalendarConnectionFailed;
use App\Services\GoogleCalendar\GoogleCalendarService;
use Illuminate\Http\JsonResponse;

class CalendarEventsController
{
    private const array NOT_CONNECTED = ['connected' => false, 'account' => null, 'events' => []];

    public function __invoke(ListCalendarEventsRequest $request, CallGoogleCalendar $callGoogleCalendar): JsonResponse
    {
        /** @var User $user */
        $user       = $request->user();
        $connection = $user->googleCalendarConnection;

        if (is_null($connection)) {
            return response()->json(self::NOT_CONNECTED);
        }

        return $this->eventsResponse($request, $callGoogleCalendar, $connection);
    }

    /**
     * A revoked access reads as not connected; Google being down answers 503 and keeps the connection.
     */
    private function eventsResponse(ListCalendarEventsRequest $request, CallGoogleCalendar $callGoogleCalendar, GoogleCalendarConnection $connection): JsonResponse
    {
        $window = $request->window();

        try {
            $events = $callGoogleCalendar->handle(
                $connection,
                fn(GoogleCalendarService $googleCalendar, string $accessToken): array => $googleCalendar->listEvents($accessToken, $window['from'], $window['to']),
            );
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
