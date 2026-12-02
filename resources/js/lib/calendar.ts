export const WEEKDAYS = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];

const pad = (value: number): string => value.toString().padStart(2, '0');

export const monthOf = (date: string): string => date.slice(0, 7);

export const shiftMonth = (month: string, months: number): string => {
    const [year, index] = month.split('-').map(Number);
    const shifted = new Date(Date.UTC(year, index - 1 + months, 1));

    return `${shifted.getUTCFullYear()}-${pad(shifted.getUTCMonth() + 1)}`;
};

export const monthLabel = (month: string): string => {
    const [year, index] = month.split('-').map(Number);

    return new Intl.DateTimeFormat('en-US', {
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(year, index - 1, 1)));
};

export const daysOf = (month: string): (string | null)[] => {
    const [year, index] = month.split('-').map(Number);
    const leading = new Date(Date.UTC(year, index - 1, 1)).getUTCDay();
    const total = new Date(Date.UTC(year, index, 0)).getUTCDate();

    return Array.from({ length: leading + total }, (_, cell) =>
        cell < leading ? null : `${month}-${pad(cell - leading + 1)}`,
    );
};

export const startOfWeek = (date: string): string => {
    const [year, month, day] = date.split('-').map(Number);
    const weekday = new Date(Date.UTC(year, month - 1, day)).getUTCDay();
    const shifted = new Date(
        Date.UTC(year, month - 1, day - ((weekday + 6) % 7)),
    );

    return shifted.toISOString().slice(0, 10);
};

export const startOfMonth = (date: string): string => `${monthOf(date)}-01`;

export const endOfMonth = (date: string): string => {
    const [year, month] = date.split('-').map(Number);

    return new Date(Date.UTC(year, month, 0)).toISOString().slice(0, 10);
};

export const formatDateRange = (
    rangeStart: string,
    rangeEnd: string,
    withYear = true,
): string => {
    const start = new Date(`${rangeStart}T00:00:00Z`);
    const end = new Date(`${rangeEnd}T00:00:00Z`);
    const sameMonth =
        start.getUTCMonth() === end.getUTCMonth() &&
        start.getUTCFullYear() === end.getUTCFullYear();
    const year = withYear ? `, ${end.getUTCFullYear()}` : '';

    const dayMonth = (date: Date, includeYear: boolean) =>
        date.toLocaleDateString('en-US', {
            month: 'short',
            day: 'numeric',
            year: includeYear ? 'numeric' : undefined,
            timeZone: 'UTC',
        });

    if (rangeStart === rangeEnd) {
        return dayMonth(start, withYear);
    }

    return sameMonth
        ? `${start.toLocaleDateString('en-US', { month: 'short', timeZone: 'UTC' })} ${start.getUTCDate()} – ${end.getUTCDate()}${year}`
        : `${dayMonth(start, false)} – ${dayMonth(end, withYear)}`;
};

export const eachDay = (rangeStart: string, rangeEnd: string): string[] => {
    const [year, month, day] = rangeStart.split('-').map(Number);
    const last = Date.parse(`${rangeEnd}T00:00:00Z`);
    const days: string[] = [];

    for (
        let cursor = Date.UTC(year, month - 1, day);
        cursor <= last;
        cursor += 86_400_000
    ) {
        days.push(new Date(cursor).toISOString().slice(0, 10));
    }

    return days;
};
