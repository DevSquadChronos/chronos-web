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
