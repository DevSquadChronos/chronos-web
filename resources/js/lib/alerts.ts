import { router } from '@inertiajs/react';
import { toast } from 'sonner';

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

/** Pause, resume and duplicate reload only the list; a failure shows an error toast and reloads it instead of opening the error page. */
export function alertActionVisit(name: string) {
    const fail = () => {
        toast.error(`Couldn't update ${name}. Try again.`);
        router.reload({ only: ['alerts', 'counts'] });

        return false;
    };

    return {
        preserveScroll: true,
        preserveState: true,
        only: ['alerts', 'counts'],
        onHttpException: fail,
        onNetworkError: fail,
    };
}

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
    const value = Number(hours);

    if (value < 1) {
        const minutes = Math.round(value * 60);

        return `${minutes} ${minutes === 1 ? 'minute' : 'minutes'}`;
    }

    return value === 1 ? '1 hour' : `${hours} hours`;
}

/** Adds a variable at the end of the message, separated by a space, without going over the limit. */
export function appendVariable(message: string, token: string): string {
    const trimmed = message.trimEnd();

    return (trimmed === '' ? token : `${trimmed} ${token}`).slice(
        0,
        MESSAGE_MAX,
    );
}

/** A message still on the previous type's default follows the new type; an edited one is kept. */
export function messageAfterTypeChange(
    message: string,
    previousDefault: string,
    nextDefault: string,
): string {
    return message === previousDefault ? nextDefault : message;
}
