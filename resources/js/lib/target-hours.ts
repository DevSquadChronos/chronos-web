export type MonthOption = {
    readonly month: string;
    readonly label: string;
    readonly workdays: number;
};

export type MonthTarget = {
    readonly month: string;
    readonly mode: 'per_workday' | 'month_total';
    readonly targetMinutes: number;
    readonly note: string | null;
    readonly workdays: number;
    readonly monthTotalMinutes: number;
    readonly dailyDisplayMinutes: number;
};

export function formatTargetDuration(
    minutes: number,
    padMinutes = false,
): string {
    const rounded = Math.round(minutes);
    const hours = Math.floor(rounded / 60);
    const rest = rounded % 60;

    if (hours === 0) {
        return `${rest}m`;
    }

    if (rest === 0 && !padMinutes) {
        return `${hours}h`;
    }

    return `${hours}h ${padMinutes ? String(rest).padStart(2, '0') : rest}m`;
}

export function dailyTargetLabel(target: MonthTarget): string {
    const prefix = target.mode === 'month_total' ? 'about ' : '';

    return `${prefix}${formatTargetDuration(target.dailyDisplayMinutes)} per workday`;
}
