<?php

declare(strict_types = 1);

use App\Models\GoogleCalendarConnection;
use App\Models\User;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

use function Pest\Laravel\getJson;

const GOOGLE_EVENTS_URL = 'https://www.googleapis.com/calendar/v3/calendars/primary/events*';

const GOOGLE_TOKEN_URL = 'https://oauth2.googleapis.com/token';

beforeEach(function (): void {
    Http::preventStrayRequests();

    config()->set('services.google.client_id', 'google-client');
    config()->set('services.google.client_secret', 'google-secret');
});

/** @param array<string, string> $query */
function calendarEventsUrl(array $query = ['from' => '2026-11-05T03:00:00.000Z', 'to' => '2026-11-07T03:00:00.000Z']): string
{
    return route('api.calendar.events.index', $query);
}

/** @param list<array<string, mixed>> $items */
function googleEventsResponse(array $items, string $timeZone = 'America/Sao_Paulo'): PromiseInterface
{
    return Http::response(['kind' => 'calendar#events', 'timeZone' => $timeZone, 'items' => $items]);
}

/** @return array<string, mixed> */
function googleEvent(string $id, string $summary, string $start, string $end, array $overrides = []): array
{
    return [
        'id'      => $id,
        'status'  => 'confirmed',
        'summary' => $summary,
        'start'   => ['dateTime' => $start],
        'end'     => ['dateTime' => $end],
        ...$overrides,
    ];
}

test('a user without a connection gets no events and google is not called', function (): void {
    getJson(calendarEventsUrl(), tokenHeaderFor(User::factory()->create()))
        ->assertOk()
        ->assertExactJson(['connected' => false, 'account' => null, 'events' => []]);

    Http::assertNothingSent();
});

test('a connected user gets the events of their primary calendar for the window', function (): void {
    $connection = GoogleCalendarConnection::factory()->create(['google_email' => 'ana@example.com', 'access_token' => 'fresh-access']);

    Http::fake([GOOGLE_EVENTS_URL => googleEventsResponse([
        googleEvent('standup_20261105', 'Standup', '2026-11-05T09:00:00-03:00', '2026-11-05T09:15:00-03:00'),
        googleEvent('planning_20261105', 'Sprint planning', '2026-11-05T15:30:00Z', '2026-11-05T16:30:00Z'),
    ])]);

    getJson(calendarEventsUrl(), tokenHeaderFor($connection->user))
        ->assertOk()
        ->assertExactJson([
            'connected' => true,
            'account'   => 'ana@example.com',
            'events'    => [
                ['id' => 'standup_20261105', 'name' => 'Standup', 'starts_at' => '2026-11-05T12:00:00.000Z', 'ends_at' => '2026-11-05T12:15:00.000Z', 'all_day' => false],
                ['id' => 'planning_20261105', 'name' => 'Sprint planning', 'starts_at' => '2026-11-05T15:30:00.000Z', 'ends_at' => '2026-11-05T16:30:00.000Z', 'all_day' => false],
            ],
        ]);

    Http::assertSentCount(1);
    Http::assertSent(fn(Request $request) => $request->method() === 'GET'
        && str_starts_with($request->url(), 'https://www.googleapis.com/calendar/v3/calendars/primary/events?')
        && $request->hasHeader('Authorization', 'Bearer fresh-access')
        && $request['timeMin'] === '2026-11-05T03:00:00.000Z'
        && $request['timeMax'] === '2026-11-07T03:00:00.000Z'
        && $request['singleEvents'] === 'true'
        && $request['orderBy'] === 'startTime'
        && $request['eventTypes'] === 'default');
});

test('cancelled and declined events are dropped, untitled and all day events are kept', function (): void {
    $connection = GoogleCalendarConnection::factory()->create();

    Http::fake([GOOGLE_EVENTS_URL => googleEventsResponse([
        ['id' => 'holiday', 'status' => 'confirmed', 'summary' => 'Holiday', 'start' => ['date' => '2026-11-05'], 'end' => ['date' => '2026-11-06']],
        googleEvent('cancelled', 'Cancelled sync', '2026-11-05T10:00:00-03:00', '2026-11-05T11:00:00-03:00', ['status' => 'cancelled']),
        googleEvent('declined', 'Declined review', '2026-11-05T11:00:00-03:00', '2026-11-05T12:00:00-03:00', ['attendees' => [
            ['email' => 'someone@example.com', 'responseStatus' => 'accepted'],
            ['email' => 'me@example.com', 'self' => true, 'responseStatus' => 'declined'],
        ]]),
        googleEvent('accepted', 'Design review', '2026-11-05T13:00:00-03:00', '2026-11-05T14:00:00-03:00', ['attendees' => [
            ['email' => 'me@example.com', 'self' => true, 'responseStatus' => 'accepted'],
        ]]),
        googleEvent('untitled', '', '2026-11-05T15:00:00-03:00', '2026-11-05T16:00:00-03:00', ['summary' => null]),
    ])]);

    $events = getJson(calendarEventsUrl(), tokenHeaderFor($connection->user))->assertOk()->json('events');

    expect($events)->toBe([
        ['id' => 'holiday', 'name' => 'Holiday', 'starts_at' => '2026-11-05T03:00:00.000Z', 'ends_at' => '2026-11-06T03:00:00.000Z', 'all_day' => true],
        ['id' => 'accepted', 'name' => 'Design review', 'starts_at' => '2026-11-05T16:00:00.000Z', 'ends_at' => '2026-11-05T17:00:00.000Z', 'all_day' => false],
        ['id' => 'untitled', 'name' => '(No title)', 'starts_at' => '2026-11-05T18:00:00.000Z', 'ends_at' => '2026-11-05T19:00:00.000Z', 'all_day' => false],
    ]);
});

test('an expired access token is refreshed before reading the calendar', function (): void {
    $this->freezeSecond();

    $connection = GoogleCalendarConnection::factory()->expired()->create(['access_token' => 'old-access', 'refresh_token' => 'the-refresh']);

    Http::fake([
        GOOGLE_TOKEN_URL  => Http::response(['access_token' => 'new-access', 'expires_in' => 3599, 'token_type' => 'Bearer']),
        GOOGLE_EVENTS_URL => googleEventsResponse([]),
    ]);

    getJson(calendarEventsUrl(), tokenHeaderFor($connection->user))
        ->assertOk()
        ->assertJson(['connected' => true, 'events' => []]);

    [[$refreshRequest], [$eventsRequest]] = Http::recorded()->all();

    expect($refreshRequest->url())->toBe(GOOGLE_TOKEN_URL)
        ->and($refreshRequest->isForm())->toBeTrue()
        ->and($refreshRequest->data())->toBe([
            'grant_type'    => 'refresh_token',
            'client_id'     => 'google-client',
            'client_secret' => 'google-secret',
            'refresh_token' => 'the-refresh',
        ])
        ->and($eventsRequest->hasHeader('Authorization', 'Bearer new-access'))->toBeTrue();

    $connection->refresh();

    expect($connection->access_token)->toBe('new-access')
        ->and($connection->refresh_token)->toBe('the-refresh')
        ->and($connection->token_expires_at->timestamp)->toBe(now()->addSeconds(3599)->timestamp);
});

test('a refresh refused by google drops the connection', function (): void {
    Log::spy();

    $connection = GoogleCalendarConnection::factory()->expired()->create();
    $user       = $connection->user;

    Http::fake([GOOGLE_TOKEN_URL => Http::response(['error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.'], 400)]);

    getJson(calendarEventsUrl(), tokenHeaderFor($user))
        ->assertOk()
        ->assertExactJson(['connected' => false, 'account' => null, 'events' => []]);

    expect(GoogleCalendarConnection::query()->count())->toBe(0);

    Log::shouldHaveReceived('warning')->with('Google Calendar access revoked', ['user_id' => $user->id])->once();
    Log::shouldHaveReceived('warning')->with('Google request failed', ['user_id' => $user->id, 'url' => GOOGLE_TOKEN_URL, 'status' => 400])->once();
});

test('a calendar read refused by google drops the connection', function (): void {
    $connection = GoogleCalendarConnection::factory()->create();

    Http::fake([GOOGLE_EVENTS_URL => Http::response(['error' => ['code' => 401, 'message' => 'Invalid Credentials']], 401)]);

    getJson(calendarEventsUrl(), tokenHeaderFor($connection->user))
        ->assertOk()
        ->assertExactJson(['connected' => false, 'account' => null, 'events' => []]);

    expect(GoogleCalendarConnection::query()->count())->toBe(0);
});

test('google being down keeps the connection and answers 503', function (): void {
    $connection = GoogleCalendarConnection::factory()->create();

    Http::fake([GOOGLE_EVENTS_URL => Http::response(['error' => ['code' => 503]], 503)]);

    getJson(calendarEventsUrl(), tokenHeaderFor($connection->user))
        ->assertServiceUnavailable()
        ->assertExactJson(['message' => "We couldn't reach Google Calendar. Try again in a few minutes."]);

    Http::assertSentCount(3);

    expect(GoogleCalendarConnection::query()->count())->toBe(1);
});

test('the window must be a valid range of at most 50 hours', function (array $query, string $field, ?string $message): void {
    $connection = GoogleCalendarConnection::factory()->create();

    $response = getJson(calendarEventsUrl($query), tokenHeaderFor($connection->user))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);

    if ($message !== null) {
        expect($response->json("errors.{$field}.0"))->toBe($message);
    }

    Http::assertNothingSent();
})->with([
    'missing from'   => [['to' => '2026-11-07T03:00:00.000Z'], 'from', null],
    'missing to'     => [['from' => '2026-11-05T03:00:00.000Z'], 'to', null],
    'to before from' => [['from' => '2026-11-05T03:00:00.000Z', 'to' => '2026-11-05T03:00:00.000Z'], 'to', 'The window must end after it starts.'],
    'over 50 hours'  => [['from' => '2026-11-05T03:00:00.000Z', 'to' => '2026-11-07T05:00:01.000Z'], 'to', 'The window cannot span more than 50 hours.'],
    'not an instant' => [['from' => '2026-11-05', 'to' => '2026-11-07T03:00:00.000Z'], 'from', 'The from must be an ISO 8601 instant carrying a time zone, such as 2026-09-04T13:00:00.000Z.'],
]);

test('guests cannot read calendar events', function (): void {
    getJson(calendarEventsUrl())->assertUnauthorized();

    Http::assertNothingSent();
});

test('an event without a start or an end is dropped', function (): void {
    $connection = GoogleCalendarConnection::factory()->create();

    Http::fake([GOOGLE_EVENTS_URL => googleEventsResponse([
        googleEvent('no-start', 'No start', '', '2026-11-05T11:00:00-03:00', ['start' => null]),
        googleEvent('no-end', 'No end', '2026-11-05T10:00:00-03:00', '', ['end' => []]),
        googleEvent('complete', 'Complete', '2026-11-05T10:00:00-03:00', '2026-11-05T11:00:00-03:00'),
    ])]);

    getJson(calendarEventsUrl(), tokenHeaderFor($connection->user))
        ->assertOk()
        ->assertJsonCount(1, 'events')
        ->assertJsonPath('events.0.id', 'complete');
});

test('an answer google sends in another shape keeps the connection and answers 503', function (array $responses): void {
    $connection = GoogleCalendarConnection::factory()->expired()->create();

    Http::fake(array_map(fn(array $body) => Http::response($body), $responses));

    getJson(calendarEventsUrl(), tokenHeaderFor($connection->user))
        ->assertServiceUnavailable()
        ->assertExactJson(['message' => "We couldn't reach Google Calendar. Try again in a few minutes."]);

    expect(GoogleCalendarConnection::query()->count())->toBe(1);
})->with([
    'refresh without a token'   => [[GOOGLE_TOKEN_URL => ['expires_in' => 3599]]],
    'refresh without an expiry' => [[GOOGLE_TOKEN_URL => ['access_token' => 'new-access']]],
    'events without a timezone' => [[GOOGLE_TOKEN_URL => ['access_token' => 'new-access', 'expires_in' => 3599], GOOGLE_EVENTS_URL => ['items' => []]]],
    'events without items'      => [[GOOGLE_TOKEN_URL => ['access_token' => 'new-access', 'expires_in' => 3599], GOOGLE_EVENTS_URL => ['timeZone' => 'UTC']]],
]);
