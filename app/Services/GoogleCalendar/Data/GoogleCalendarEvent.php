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
        $id = data_get($item, 'id');

        if (!is_string($id) || data_get($item, 'status') === 'cancelled' || self::declinedBySelf($item)) {
            return null;
        }

        $startsAt = self::instant(data_get($item, 'start'), $calendarTimezone);
        $endsAt   = self::instant(data_get($item, 'end'), $calendarTimezone);

        if (is_null($startsAt) || is_null($endsAt)) {
            return null;
        }

        $summary = data_get($item, 'summary');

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
        $hangoutLink = data_get($item, 'hangoutLink');

        if (is_string($hangoutLink) && $hangoutLink !== '') {
            return true;
        }

        $entryPoints = data_get($item, 'conferenceData.entryPoints');

        if (is_array($entryPoints) && array_any($entryPoints, fn(mixed $entryPoint): bool => data_get($entryPoint, 'entryPointType') === 'video')) {
            return true;
        }

        return array_any(['location', 'description'], fn(string $field): bool => is_string($item[$field] ?? null) && preg_match(self::CALL_LINK_PATTERN, $item[$field]) === 1);
    }

    /** @param array<array-key, mixed> $item */
    private static function declinedBySelf(array $item): bool
    {
        $attendees = data_get($item, 'attendees');

        foreach (is_array($attendees) ? $attendees : [] as $attendee) {
            if (data_get($attendee, 'self') === true) {
                return data_get($attendee, 'responseStatus') === 'declined';
            }
        }

        return false;
    }

    private static function instant(mixed $time, string $calendarTimezone): ?CarbonImmutable
    {
        $dateTime = data_get($time, 'dateTime');
        $date     = data_get($time, 'date');

        return match (true) {
            is_string($dateTime) => CarbonImmutable::parse($dateTime)->utc(),
            is_string($date)     => CarbonImmutable::parse($date, $calendarTimezone)->startOfDay()->utc(),
            default              => null,
        };
    }
}
