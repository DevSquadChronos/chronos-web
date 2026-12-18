<?php

declare(strict_types = 1);

namespace App\Services\GoogleCalendar\Data;

use Carbon\CarbonImmutable;

readonly class GoogleCalendarEvent
{
    public function __construct(
        public string $id,
        public string $name,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
        public bool $allDay,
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

        if ($startsAt === null || $endsAt === null) {
            return null;
        }

        $summary = $item['summary'] ?? null;

        return new self(
            id: $id,
            name: is_string($summary) && trim($summary) !== '' ? $summary : '(No title)',
            startsAt: $startsAt,
            endsAt: $endsAt,
            allDay: is_array($item['start']) && isset($item['start']['date']),
        );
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
        $dateTime = is_array($time) ? data_get($time, 'dateTime') : null;
        $date     = is_array($time) ? data_get($time, 'date') : null;

        return match (true) {
            is_string($dateTime) => CarbonImmutable::parse($dateTime)->utc(),
            is_string($date)     => CarbonImmutable::parse($date, $calendarTimezone)->startOfDay()->utc(),
            default              => null,
        };
    }
}
