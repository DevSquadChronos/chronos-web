<?php

declare(strict_types = 1);

namespace App\Services\GoogleCalendar\Data;

use Carbon\CarbonImmutable;

readonly class GoogleCalendarEvent
{
    private const string CALL_LINK_PATTERN = '~https?://(?:[\w-]+\.)*(?:zoom\.us|zoom\.com|teams\.microsoft\.com|teams\.live\.com|webex\.com|meet\.google\.com)/~i';

    public function __construct(
        public string $id,
        public string $name,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
        public bool $allDay,
        public bool $hasCallLink = false,
    ) {}

    /** @param array<array-key, mixed> $item */
    public static function fromArray(array $item, string $calendarTimezone): ?self
    {
        $id = $item['id'] ?? null;

        if (!is_string($id) || ($item['status'] ?? null) === 'cancelled' || self::declinedBySelf($item)) {
            return null;
        }

        $startsAt = self::instant($item['start'] ?? null, $calendarTimezone);
        $endsAt   = self::instant($item['end'] ?? null, $calendarTimezone);

        if (is_null($startsAt) || is_null($endsAt)) {
            return null;
        }

        $summary = $item['summary'] ?? null;

        return new self(
            id: $id,
            name: is_string($summary) && trim($summary) !== '' ? $summary : '(No title)',
            startsAt: $startsAt,
            endsAt: $endsAt,
            allDay: is_array($item['start']) && isset($item['start']['date']),
            hasCallLink: self::hasCallLink($item),
        );
    }

    /** @param array<array-key, mixed> $item */
    private static function hasCallLink(array $item): bool
    {
        if (is_string($item['hangoutLink'] ?? null) && $item['hangoutLink'] !== '') {
            return true;
        }

        $conferenceData = $item['conferenceData'] ?? null;
        $entryPoints    = is_array($conferenceData) && is_array($conferenceData['entryPoints'] ?? null) ? $conferenceData['entryPoints'] : [];

        if (array_any($entryPoints, fn($entryPoint) => is_array($entryPoint) && ($entryPoint['entryPointType'] ?? null) === 'video')) {
            return true;
        }

        return array_any(['location', 'description'], fn($field) => is_string($item[$field] ?? null) && preg_match(self::CALL_LINK_PATTERN, $item[$field]) === 1);
    }

    /** @param array<array-key, mixed> $item */
    private static function declinedBySelf(array $item): bool
    {
        foreach (is_array($item['attendees'] ?? null) ? $item['attendees'] : [] as $attendee) {
            if (is_array($attendee) && ($attendee['self'] ?? false) === true) {
                return ($attendee['responseStatus'] ?? null) === 'declined';
            }
        }

        return false;
    }

    private static function instant(mixed $time, string $calendarTimezone): ?CarbonImmutable
    {
        $dateTime = is_array($time) ? ($time['dateTime'] ?? null) : null;
        $date     = is_array($time) ? ($time['date'] ?? null) : null;

        return match (true) {
            is_string($dateTime) => CarbonImmutable::parse($dateTime)->utc(),
            is_string($date)     => CarbonImmutable::parse($date, $calendarTimezone)->startOfDay()->utc(),
            default              => null,
        };
    }
}
