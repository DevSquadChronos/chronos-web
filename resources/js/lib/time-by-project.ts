export function formatHours(hours: number): string {
    return `${hours.toFixed(1)}h`;
}

export function truncateProjectLabel(label: string, maxLength = 15): string {
    return label.length > maxLength
        ? `${label.slice(0, maxLength - 1)}…`
        : label;
}
