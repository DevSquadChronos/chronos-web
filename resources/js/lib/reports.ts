export const TODAY_TAB = 'today';

export function formatWholeHours(seconds: number): string {
    return `${Math.round(seconds / 3600)}h`;
}
