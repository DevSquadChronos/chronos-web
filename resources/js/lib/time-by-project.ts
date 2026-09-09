export function formatHours(hours: number): string {
    return `${Number.isInteger(hours) ? hours : hours.toFixed(1)}h`;
}
