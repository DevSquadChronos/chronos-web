<?php

declare(strict_types = 1);

use App\Services\GoogleCalendar\Data\GoogleCalendarEvent;

/**
 * @param array<string, mixed> $overrides
 * @return array<string, mixed>
 */
function callLinkItem(array $overrides = []): array
{
    return [
        'id'      => 'event-1',
        'status'  => 'confirmed',
        'summary' => 'Sync',
        'start'   => ['dateTime' => '2026-10-21T10:00:00Z'],
        'end'     => ['dateTime' => '2026-10-21T11:00:00Z'],
        ...$overrides,
    ];
}

test('an event has a call link when google attaches conference data', function (array $overrides): void {
    $event = GoogleCalendarEvent::fromArray(callLinkItem($overrides), 'UTC');

    expect($event?->hasCallLink)->toBeTrue();
})->with([
    'hangout link'         => [['hangoutLink' => 'https://meet.google.com/abc-defg-hij']],
    'video entry point'    => [['conferenceData' => ['entryPoints' => [['entryPointType' => 'phone'], ['entryPointType' => 'video', 'uri' => 'https://x.test/room']]]]],
    'zoom url in location' => [['location' => 'https://acme.zoom.us/j/123456789']],
    'teams url in notes'   => [['description' => 'Join: https://teams.microsoft.com/l/meetup-join/abc']],
    'webex url in notes'   => [['description' => '<a href="https://acme.webex.com/meet/ana">room</a>']],
]);

test('an event without a call link is not a meeting', function (array $overrides): void {
    $event = GoogleCalendarEvent::fromArray(callLinkItem($overrides), 'UTC');

    expect($event?->hasCallLink)->toBeFalse();
})->with([
    'plain event'          => [[]],
    'physical location'    => [['location' => 'Room 4, 2nd floor']],
    'phone entry point'    => [['conferenceData' => ['entryPoints' => [['entryPointType' => 'phone']]]]],
    'unrelated link'       => [['description' => 'Agenda: https://docs.example.com/zoom.us/notes']],
    'malformed conference' => [['conferenceData' => 'broken', 'hangoutLink' => '']],
]);
