<?php

declare(strict_types = 1);

namespace App\Services\GoogleCalendar;

use App\Services\GoogleCalendar\Data\GoogleCalendarEvent;
use App\Services\GoogleCalendar\Data\GoogleTokens;
use App\Services\GoogleCalendar\Exceptions\GoogleCalendarConnectionFailed;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class GoogleCalendarService
{
    private const string TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const string REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    private const string EVENTS_URL = 'https://www.googleapis.com/calendar/v3/calendars/primary/events';

    private const int MAX_EVENTS = 250;

    private const int TIMEOUT_SECONDS = 10;

    private const int CONNECT_TIMEOUT_SECONDS = 5;

    private const int RETRY_TIMES = 3;

    private const int RETRY_SLEEP_MILLISECONDS = 100;

    private const int MAX_RETRY_AFTER_SECONDS = 30;

    private const array MISSING_EVENT_STATUSES = [404, 410];

    /** @throws GoogleCalendarConnectionFailed */
    public function refreshTokens(string $refreshToken): GoogleTokens
    {
        $response = $this->send(self::TOKEN_URL, fn(PendingRequest $request) => $request->asForm()->post(self::TOKEN_URL, [
            'grant_type'    => 'refresh_token',
            'client_id'     => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'refresh_token' => $refreshToken,
        ]), $this->revokedOrUnreachable(...));

        return GoogleTokens::fromResponse($response);
    }

    /**
     * @return list<GoogleCalendarEvent>
     *
     * @throws GoogleCalendarConnectionFailed
     */
    public function listEvents(string $accessToken, CarbonInterface $from, CarbonInterface $to): array
    {
        $response = $this->send(self::EVENTS_URL, fn(PendingRequest $request) => $request->withToken($accessToken)->get(self::EVENTS_URL, [
            'timeMin'      => $from->toImmutable()->utc()->toIso8601ZuluString('millisecond'),
            'timeMax'      => $to->toImmutable()->utc()->toIso8601ZuluString('millisecond'),
            'singleEvents' => 'true',
            'orderBy'      => 'startTime',
            'eventTypes'   => 'default',
            'maxResults'   => self::MAX_EVENTS,
        ]), $this->revokedOrUnreachable(...));

        $timezone = $response->json('timeZone');
        $items    = $response->json('items');

        if (!is_string($timezone) || !is_array($items)) {
            throw GoogleCalendarConnectionFailed::unreachable();
        }

        $events = [];

        foreach (array_filter($items, is_array(...)) as $item) {
            $event = GoogleCalendarEvent::fromArray($item, $timezone);

            if ($event instanceof GoogleCalendarEvent) {
                $events[] = $event;
            }
        }

        return $events;
    }

    /** @throws GoogleCalendarConnectionFailed */
    public function findEvent(string $accessToken, string $eventId): ?GoogleCalendarEvent
    {
        $url = self::EVENTS_URL . '/' . rawurlencode($eventId);

        $response = $this->send(
            $url,
            fn(PendingRequest $request) => $request->withToken($accessToken)->get($url),
            $this->revokedOrUnreachable(...),
            self::MISSING_EVENT_STATUSES,
        );

        if ($response->failed()) {
            return null;
        }

        $item = $response->json();

        if (!is_array($item)) {
            throw GoogleCalendarConnectionFailed::unreachable();
        }

        return GoogleCalendarEvent::fromArray($item, 'UTC');
    }

    /** @throws GoogleCalendarConnectionFailed */
    public function revoke(string $token): void
    {
        $this->send(
            self::REVOKE_URL,
            fn(PendingRequest $request) => $request->asForm()->post(self::REVOKE_URL, ['token' => $token]),
            fn()                        => GoogleCalendarConnectionFailed::unreachable(),
        );
    }

    /**
     * @param Closure(PendingRequest): Response $call
     * @param Closure(?Response): GoogleCalendarConnectionFailed $failure
     * @param list<int> $expectedFailureStatuses
     *
     * @throws GoogleCalendarConnectionFailed
     */
    private function send(string $url, Closure $call, Closure $failure, array $expectedFailureStatuses = []): Response
    {
        try {
            $response = $call($this->request());
        } catch (ConnectionException) {
            $this->logFailure($url, null);

            throw $failure(null);
        }

        if ($response->failed() && !in_array($response->status(), $expectedFailureStatuses, true)) {
            $this->logFailure($url, $response->status());

            throw $failure($response);
        }

        return $response;
    }

    private function revokedOrUnreachable(?Response $response): GoogleCalendarConnectionFailed
    {
        $revoked = $response instanceof Response
            && ($response->unauthorized() || $response->json('error') === 'invalid_grant');

        return $revoked ? GoogleCalendarConnectionFailed::accessRevoked() : GoogleCalendarConnectionFailed::unreachable();
    }

    private function logFailure(string $url, ?int $status): void
    {
        Log::warning('Google request failed', [
            'user_id' => auth()->id(),
            'url'     => $url,
            'status'  => $status,
        ]);
    }

    private function request(): PendingRequest
    {
        return Http::timeout(self::TIMEOUT_SECONDS)
            ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
            ->retry(
                self::RETRY_TIMES,
                $this->retryDelay(...),
                fn(Throwable $exception) => $exception instanceof ConnectionException
                    || ($exception instanceof RequestException
                        && ($exception->response->serverError() || $exception->response->tooManyRequests())),
                throw: false,
            )
            ->acceptJson();
    }

    private function retryDelay(int $attempt, mixed $exception): int
    {
        if ($exception instanceof RequestException && $exception->response->tooManyRequests()) {
            $retryAfter = (int) $exception->response->header('Retry-After');

            return min(max($retryAfter, 1), self::MAX_RETRY_AFTER_SECONDS) * 1000;
        }

        return self::RETRY_SLEEP_MILLISECONDS;
    }
}
