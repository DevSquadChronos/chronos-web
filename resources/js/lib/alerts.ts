export const MESSAGE_MAX = 200;

/** Opening or closing the alert sheet reloads only the sheet's props, so the list stays as it is. */
export const SHEET_VISIT: {
    only: string[];
    preserveState: true;
    preserveScroll: true;
} = {
    only: ['editor', 'formOptions'],
    preserveState: true,
    preserveScroll: true,
};

/** Example values the preview fills the message variables with. */
export const EXAMPLE_VALUES: Record<string, string> = {
    '{member}': 'Emily',
    '{task}': 'Design system audit',
    '{project}': 'Chronos Redesign',
    '{hours}': '2h',
    '{percent}': '80%',
    '{estimate}': '10h',
    '{tracked}': '8h',
    '{idle}': '22%',
};

export function fillExampleValues(message: string): string {
    const filled = Object.entries(EXAMPLE_VALUES).reduce(
        (text, [token, value]) => text.split(token).join(value),
        message,
    );

    return filled === '' ? '–' : filled;
}

export function hoursLabel(hours: string): string {
    if (hours === '0.5') {
        return '30 minutes';
    }

    return hours === '1' ? '1 hour' : `${hours} hours`;
}
