<?php

declare(strict_types = 1);

use App\Services\GoogleCalendar\GoogleCalendarService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Http::preventStrayRequests();
});

/** @return array<string, mixed> */
function pagedEvent(string $id): array
{
    return [
        'id'    => $id,
        'start' => ['dateTime' => '2026-10-21T10:00:00Z'],
        'end'   => ['dateTime' => '2026-10-21T11:00:00Z'],
    ];
}

test('listing events follows the next page token until google has no more pages', function (): void {
    Http::fake(['https://www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::sequence()
        ->push(['timeZone' => 'UTC', 'items' => [pagedEvent('one')], 'nextPageToken' => 'page-2'])
        ->push(['timeZone' => 'UTC', 'items' => [pagedEvent('two')], 'nextPageToken' => 'page-3'])
        ->push(['timeZone' => 'UTC', 'items' => [pagedEvent('three')]]),
    ]);

    $events = app(GoogleCalendarService::class)->listEvents(
        'access',
        CarbonImmutable::parse('2026-10-01T00:00:00Z'),
        CarbonImmutable::parse('2026-10-30T00:00:00Z'),
    );

    expect(array_map(fn($event) => $event->id, $events))->toBe(['one', 'two', 'three']);

    Http::assertSentCount(3);
    Http::assertSent(fn(Request $request) => ($request['pageToken'] ?? null) === 'page-2');
    Http::assertSent(fn(Request $request) => !isset($request['pageToken']));
});

test('listing events stops after the page cap even if google keeps returning tokens', function (): void {
    Http::fake(['https://www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response(
        ['timeZone' => 'UTC', 'items' => [pagedEvent('loop')], 'nextPageToken' => 'again'],
    )]);

    app(GoogleCalendarService::class)->listEvents(
        'access',
        CarbonImmutable::parse('2026-10-01T00:00:00Z'),
        CarbonImmutable::parse('2026-10-30T00:00:00Z'),
    );

    Http::assertSentCount(10);
});
