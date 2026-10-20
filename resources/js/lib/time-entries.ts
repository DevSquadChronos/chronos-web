export const SECONDS_IN_DAY = 86400;

export function formatDuration(seconds: number): string {
    const safe = Math.max(0, Math.round(seconds));

    if (safe === 0) {
        return '0m';
    }

    if (safe < 60) {
        return '<1m';
    }

    const hours = Math.floor(safe / 3600);
    const minutes = Math.floor((safe % 3600) / 60);

    if (hours === 0) {
        return `${minutes}m`;
    }

    return minutes === 0 ? `${hours}h` : `${hours}h ${minutes}m`;
}

export function formatClock(instant: string | null, timezone: string): string {
    if (instant === null) {
        return '—';
    }

    return new Intl.DateTimeFormat('en-GB', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
        timeZone: timezone,
    }).format(new Date(instant));
}

export type TimeFormat = '12h' | '24h';

export const EDIT_TIME_FORMAT: TimeFormat = '12h';

const LAST_CLOCK_MINUTES = 23 * 60 + 45;

export function formatClockValue(clock: string, format: TimeFormat): string {
    const minutes = clockMinutes(clock);

    if (minutes === null) {
        return clock;
    }

    if (format === '24h') {
        return minutesToClock(minutes);
    }

    const hours = Math.floor(minutes / 60);
    const period = hours < 12 ? 'AM' : 'PM';

    return `${hours % 12 || 12}:${String(minutes % 60).padStart(2, '0')} ${period}`;
}

export function formatTime(
    instant: string | null,
    timezone: string,
    format: TimeFormat,
): string {
    if (instant === null) {
        return '—';
    }

    return formatClockValue(formatClock(instant, timezone), format);
}

export function parseClock(text: string): string | null {
    const match = /^(\d{1,2})(?::?(\d{2}))?(a|am|p|pm)?$/.exec(
        text.trim().toLowerCase().replace(/\s+/g, ''),
    );

    if (!match) {
        return null;
    }

    const rawHours = Number(match[1]);
    const minutes = Number(match[2] ?? '0');
    const period = match[3]?.charAt(0);

    if (minutes > 59) {
        return null;
    }

    if (period === undefined) {
        return rawHours > 23 ? null : minutesToClock(rawHours * 60 + minutes);
    }

    if (rawHours < 1 || rawHours > 12) {
        return null;
    }

    const hours = (rawHours % 12) + (period === 'p' ? 12 : 0);

    return minutesToClock(hours * 60 + minutes);
}

export function addMinutesToClock(clock: string, minutes: number): string {
    const start = clockMinutes(clock);

    if (start === null) {
        return '';
    }

    return minutesToClock(Math.min(LAST_CLOCK_MINUTES, start + minutes));
}

export function clockMinutes(clock: string): number | null {
    const match = /^(\d{2}):(\d{2})$/.exec(clock);

    if (!match) {
        return null;
    }

    const hours = Number(match[1]);
    const minutes = Number(match[2]);

    return hours > 23 || minutes > 59 ? null : hours * 60 + minutes;
}

function minutesToClock(minutes: number): string {
    return `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;
}

export function formatTimeOfDay(instant: string, timezone: string): string {
    return new Intl.DateTimeFormat('en-US', {
        hour: 'numeric',
        minute: '2-digit',
        timeZone: timezone,
    }).format(new Date(instant));
}

export function formatDayLabel(date: string, timezone: string): string {
    return new Intl.DateTimeFormat('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        timeZone: timezone,
    }).format(dayStart(date, timezone));
}

export function resolveBrowserTimezone(): string {
    return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
}

export function shiftDate(date: string, days: number): string {
    const [year, month, day] = date.split('-').map(Number);
    const shifted = new Date(Date.UTC(year, month - 1, day + days));

    return shifted.toISOString().slice(0, 10);
}

export function localDateOf(instant: string, timezone: string): string {
    return new Intl.DateTimeFormat('en-CA', { timeZone: timezone }).format(
        new Date(instant),
    );
}

export function todayIn(timezone: string): string {
    return localDateOf(new Date().toISOString(), timezone);
}

export function secondsIntoDay(
    instant: string,
    date: string,
    timezone: string,
): number {
    const elapsed =
        (new Date(instant).getTime() - dayStart(date, timezone).getTime()) /
        1000;

    return Math.min(SECONDS_IN_DAY, Math.max(0, elapsed));
}
export function maskClock(value: string): string {
    const cleaned = value.replace(/[^\d:]/g, '');
    const separator = cleaned.indexOf(':');

    if (separator === -1) {
        const digits = cleaned.slice(0, 4);

        return digits.length > 2
            ? `${digits.slice(0, 2)}:${digits.slice(2)}`
            : digits;
    }

    const hours = cleaned.slice(0, separator).slice(0, 2);
    const minutes = cleaned
        .slice(separator + 1)
        .replace(/:/g, '')
        .slice(0, 2);

    return `${hours}:${minutes}`;
}

export function roundDownToStep(
    clock: string,
    stepMinutes: number,
): string | null {
    const match = /^(\d{1,2}):(\d{2})$/.exec(clock.trim());

    if (!match) {
        return null;
    }

    const hours = Number(match[1]);
    const minutes = Number(match[2]);

    if (hours > 23 || minutes > 59) {
        return null;
    }

    const rounded = minutes - (minutes % stepMinutes);

    return `${String(hours).padStart(2, '0')}:${String(rounded).padStart(2, '0')}`;
}

export function clockToInstant(
    clock: string,
    date: string,
    timezone: string,
): string | null {
    const match = /^(\d{1,2}):(\d{2})$/.exec(clock.trim());

    if (!match) {
        return null;
    }

    const hours = Number(match[1]);
    const minutes = Number(match[2]);

    if (hours > 23 || minutes > 59) {
        return null;
    }

    const instant = new Date(
        dayStart(date, timezone).getTime() +
            (hours * 3600 + minutes * 60) * 1000,
    );

    return instant.toISOString().replace(/\.\d{3}Z$/, '.000Z');
}

function dayStart(date: string, timezone: string): Date {
    const [year, month, day] = date.split('-').map(Number);
    const guess = Date.UTC(year, month - 1, day);

    return new Date(guess + offsetOf(new Date(guess), timezone));
}

function offsetOf(instant: Date, timezone: string): number {
    const parts = new Intl.DateTimeFormat('en-US', {
        timeZone: timezone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: false,
    }).formatToParts(instant);

    const read = (type: string): number =>
        Number(parts.find((part) => part.type === type)?.value ?? '0');

    const asUtc = Date.UTC(
        read('year'),
        read('month') - 1,
        read('day'),
        read('hour') % 24,
        read('minute'),
        read('second'),
    );

    return instant.getTime() - asUtc;
}
