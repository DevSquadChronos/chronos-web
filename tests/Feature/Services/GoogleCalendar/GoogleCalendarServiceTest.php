<?php

declare(strict_types = 1);

use App\Services\GoogleCalendar\GoogleCalendarService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

test('a rate limited request waits at most 30 seconds before retrying, however long google asks', function (): void {
    Sleep::fake();

    Http::fake([
        'https://www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::sequence()
            ->push(['error' => ['code' => 429]], 429, ['Retry-After' => '120'])
            ->push(['timeZone' => 'UTC', 'items' => []]),
    ]);

    $events = app(GoogleCalendarService::class)->listEvents(
        'access-token',
        CarbonImmutable::parse('2026-09-15 00:00:00'),
        CarbonImmutable::parse('2026-09-16 00:00:00'),
    );

    expect($events)->toBeEmpty();

    Http::assertSentCount(2);
    Sleep::assertSlept(fn(CarbonInterval $duration): bool => (int) $duration->totalSeconds === 30);
});

test('an event google reports as missing or deleted is returned as absent without a failure log', function (int $status): void {
    Log::spy();

    Http::fake([
        'https://www.googleapis.com/calendar/v3/calendars/primary/events/*' => Http::response(['error' => ['code' => $status]], $status),
    ]);

    $event = app(GoogleCalendarService::class)->findEvent('access-token', 'event-id');

    expect($event)->toBeNull();

    Log::shouldNotHaveReceived('warning');
})->with([
    'missing' => 404,
    'deleted' => 410,
]);
