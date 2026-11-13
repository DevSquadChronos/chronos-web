<?php

declare(strict_types = 1);

use App\Actions\Reports\MeasureMeetingTime;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\DashboardPeriod;
use App\Models\GoogleCalendarConnection;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

const MEETING_EVENTS_URL = 'https://www.googleapis.com/calendar/v3/calendars/primary/events*';

beforeEach(function (): void {
    Http::preventStrayRequests();
    Cache::flush();

    $this->window = DashboardWindowDTO::forDates(DashboardPeriod::Range, '2026-10-20', '2026-10-22', 'UTC');
});

/**
 * @param array<string, mixed> $overrides
 * @return array<string, mixed>
 */
function meetingEvent(string $id, string $start, string $end, array $overrides = []): array
{
    return [
        'id'          => $id,
        'status'      => 'confirmed',
        'summary'     => 'Sync',
        'hangoutLink' => 'https://meet.google.com/abc-defg-hij',
        'start'       => ['dateTime' => $start],
        'end'         => ['dateTime' => $end],
        ...$overrides,
    ];
}

/** @param list<array<string, mixed>> $items */
function fakeGoogleEvents(array $items): void
{
    Http::fake([MEETING_EVENTS_URL => Http::response(['timeZone' => 'UTC', 'items' => $items])]);
}

function connectedPerson(string $accessToken = 'access'): User
{
    return GoogleCalendarConnection::factory()->create(['access_token' => $accessToken])->user;
}

test('only timed events with a call link count as meeting time', function (): void {
    $person = connectedPerson();

    fakeGoogleEvents([
        meetingEvent('call', '2026-10-21T10:00:00Z', '2026-10-21T11:00:00Z'),
        meetingEvent('no-link', '2026-10-21T12:00:00Z', '2026-10-21T13:00:00Z', ['hangoutLink' => null]),
        meetingEvent('all-day', '2026-10-21T00:00:00Z', '2026-10-22T00:00:00Z', ['start' => ['date' => '2026-10-21'], 'end' => ['date' => '2026-10-22']]),
        meetingEvent('declined', '2026-10-21T14:00:00Z', '2026-10-21T15:00:00Z', ['attendees' => [['self' => true, 'responseStatus' => 'declined']]]),
        meetingEvent('cancelled', '2026-10-21T16:00:00Z', '2026-10-21T17:00:00Z', ['status' => 'cancelled']),
    ]);

    expect(app(MeasureMeetingTime::class)->handle([$person->id], $this->window))->toBe([$person->id => 3600]);
});

test('overlapping events are counted once', function (): void {
    $person = connectedPerson();

    fakeGoogleEvents([
        meetingEvent('first', '2026-10-21T10:00:00Z', '2026-10-21T11:00:00Z'),
        meetingEvent('second', '2026-10-21T10:30:00Z', '2026-10-21T11:30:00Z'),
        meetingEvent('inside', '2026-10-21T10:15:00Z', '2026-10-21T10:45:00Z'),
        meetingEvent('later', '2026-10-21T13:00:00Z', '2026-10-21T13:30:00Z'),
    ]);

    expect(app(MeasureMeetingTime::class)->handle([$person->id], $this->window))->toBe([$person->id => 5400 + 1800]);
});

test('events crossing the window edges only count the part inside', function (): void {
    $person = connectedPerson();

    fakeGoogleEvents([
        meetingEvent('before', '2026-10-19T23:00:00Z', '2026-10-20T01:00:00Z'),
        meetingEvent('after', '2026-10-22T23:30:00Z', '2026-10-23T01:00:00Z'),
    ]);

    expect(app(MeasureMeetingTime::class)->handle([$person->id], $this->window))->toBe([$person->id => 3600 + 1800]);
});

test('a connected person without meetings has zero seconds and a person without a connection has none', function (): void {
    $connected    = connectedPerson();
    $notConnected = User::factory()->create();

    fakeGoogleEvents([meetingEvent('call', '2026-10-21T10:00:00Z', '2026-10-21T11:00:00Z')]);
    $result = app(MeasureMeetingTime::class)->handle([$connected->id, $notConnected->id], $this->window);

    expect($result)->toBe([$connected->id => 3600, $notConnected->id => null]);
});

test('the source is unavailable when nobody listed has a connection and google is not called', function (): void {
    $person = User::factory()->create();

    expect(app(MeasureMeetingTime::class)->handle([$person->id], $this->window))->toBeNull();

    Http::assertNothingSent();
});

test('people outside the given ids are never read', function (): void {
    $listed  = connectedPerson('listed-token');
    $outside = connectedPerson('outside-token');

    fakeGoogleEvents([meetingEvent('call', '2026-10-21T10:00:00Z', '2026-10-21T11:00:00Z')]);
    app(MeasureMeetingTime::class)->handle([$listed->id], $this->window);

    Http::assertSentCount(1);
    Http::assertSent(fn(Request $request) => $request->hasHeader('Authorization', 'Bearer listed-token'));
    expect($outside->id)->not->toBe($listed->id);
});

test('a revoked token drops the connection and leaves that person without calendar data', function (): void {
    $revoked = connectedPerson('revoked-token');
    $healthy = connectedPerson('healthy-token');

    Http::fake([MEETING_EVENTS_URL => fn(Request $request) => $request->hasHeader('Authorization', 'Bearer revoked-token')
        ? Http::response(['error' => ['code' => 401]], 401)
        : Http::response(['timeZone' => 'UTC', 'items' => [meetingEvent('call', '2026-10-21T10:00:00Z', '2026-10-21T11:00:00Z')]])]);

    $result = app(MeasureMeetingTime::class)->handle([$revoked->id, $healthy->id], $this->window);

    expect($result)->toBe([$revoked->id => null, $healthy->id => 3600])
        ->and(GoogleCalendarConnection::query()->where('user_id', $revoked->id)->exists())->toBeFalse();
});

test('google being unreachable for one person is logged and does not fail the others', function (): void {
    Log::spy();

    $failing = connectedPerson('failing-token');
    $healthy = connectedPerson('healthy-token');

    Http::fake([MEETING_EVENTS_URL => fn(Request $request) => $request->hasHeader('Authorization', 'Bearer failing-token')
        ? Http::response('boom', 400)
        : Http::response(['timeZone' => 'UTC', 'items' => [meetingEvent('call', '2026-10-21T10:00:00Z', '2026-10-21T11:00:00Z')]])]);

    $result = app(MeasureMeetingTime::class)->handle([$failing->id, $healthy->id], $this->window);

    expect($result)->toBe([$failing->id => null, $healthy->id => 3600])
        ->and(GoogleCalendarConnection::query()->where('user_id', $failing->id)->exists())->toBeTrue();

    Log::shouldHaveReceived('warning')->withArgs(fn(string $message) => $message === 'Meeting time unavailable for a person');
});

test('a second read inside the cache window does not call google again', function (): void {
    $person = connectedPerson();

    fakeGoogleEvents([meetingEvent('call', '2026-10-21T10:00:00Z', '2026-10-21T11:00:00Z')]);

    $first  = app(MeasureMeetingTime::class)->handle([$person->id], $this->window);
    $second = app(MeasureMeetingTime::class)->handle([$person->id], $this->window);

    expect($second)->toBe($first);
    Http::assertSentCount(1);
});

test('a disconnected person is no longer reported even while their result is cached', function (): void {
    $person = connectedPerson();

    fakeGoogleEvents([meetingEvent('call', '2026-10-21T10:00:00Z', '2026-10-21T11:00:00Z')]);
    app(MeasureMeetingTime::class)->handle([$person->id], $this->window);

    GoogleCalendarConnection::query()->where('user_id', $person->id)->delete();

    expect(app(MeasureMeetingTime::class)->handle([$person->id], $this->window))->toBeNull();
});

test('a cached value that the store returns as a numeric string is still a cache hit', function (): void {
    $person = connectedPerson();

    Cache::shouldReceive('get')->once()->andReturn('3600');

    expect(app(MeasureMeetingTime::class)->handle([$person->id], $this->window))->toBe([$person->id => 3600]);

    Http::assertNothingSent();
});
