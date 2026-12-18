export type TimezoneOption = {
    value: string;
    label: string;
    offsetMinutes: number;
};

const FALLBACK_ZONES = [
    'America/Los_Angeles',
    'America/Denver',
    'America/Chicago',
    'America/New_York',
    'America/Lima',
    'America/Sao_Paulo',
    'Europe/London',
    'Europe/Lisbon',
    'Europe/Madrid',
    'Europe/Berlin',
    'Europe/Kyiv',
    'Asia/Dubai',
    'Asia/Karachi',
    'Asia/Kolkata',
    'Asia/Singapore',
    'Asia/Tokyo',
    'Australia/Sydney',
    'UTC',
];

export function resolveBrowserTimezone(): string {
    return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
}

export function listTimezones(): TimezoneOption[] {
    return supportedZones()
        .map(toOption)
        .sort(
            (a, b) =>
                a.offsetMinutes - b.offsetMinutes ||
                a.label.localeCompare(b.label),
        );
}

export function describeTimezone(zone: string): string {
    return toOption(zone).label;
}

function supportedZones(): string[] {
    const supported = (
        Intl as typeof Intl & {
            supportedValuesOf?: (key: string) => string[];
        }
    ).supportedValuesOf;

    if (typeof supported !== 'function') {
        return FALLBACK_ZONES;
    }

    try {
        return supported('timeZone');
    } catch {
        return FALLBACK_ZONES;
    }
}

function toOption(zone: string): TimezoneOption {
    const offsetMinutes = offsetOf(zone);
    const sign = offsetMinutes < 0 ? '-' : '+';
    const absolute = Math.abs(offsetMinutes);
    const hours = String(Math.floor(absolute / 60)).padStart(2, '0');
    const minutes = String(absolute % 60).padStart(2, '0');

    const segments = zone.split('/');
    const region =
        segments.length > 1 ? segments[0].replaceAll('_', ' ') : null;
    const city = (segments.at(-1) ?? zone).replaceAll('_', ' ');
    const regionSuffix = region === null ? '' : `, ${region}`;

    return {
        value: zone,
        label: `(UTC ${sign}${hours}:${minutes}) ${city}${regionSuffix}`,
        offsetMinutes,
    };
}

function offsetOf(zone: string): number {
    try {
        const parts = new Intl.DateTimeFormat('en-US', {
            timeZone: zone,
            timeZoneName: 'longOffset',
        }).formatToParts(new Date());

        const name =
            parts.find((part) => part.type === 'timeZoneName')?.value ?? 'GMT';
        const match = /GMT([+-])(\d{2}):(\d{2})/.exec(name);

        if (!match) {
            return 0;
        }

        const magnitude = Number(match[2]) * 60 + Number(match[3]);

        return match[1] === '-' ? -magnitude : magnitude;
    } catch {
        return 0;
    }
}
