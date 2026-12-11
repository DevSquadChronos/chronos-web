import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import { DEFAULT_LOCALE_TAG, formatNumber } from '@/lib/format';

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
export function alertActionVisit(failureMessage: string) {
    const fail = () => {
        toast.error(failureMessage);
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

/** Example values the preview fills the message variables with. Task and project names are translated by the caller. */
export const EXAMPLE_VALUES: Record<string, string> = {
    '{member}': 'Emily',
    '{hours}': '2h',
    '{percent}': '80%',
    '{estimate}': '10h',
    '{tracked}': '8h',
    '{idle}': '22%',
};

export function fillExampleValues(
    message: string,
    examples: Readonly<Record<string, string>>,
): string {
    const filled = Object.entries({ ...EXAMPLE_VALUES, ...examples }).reduce(
        (text, [token, value]) => text.split(token).join(value),
        message,
    );

    return filled === '' ? '–' : filled;
}

export function hoursLabel(
    hours: string,
    locale: string = DEFAULT_LOCALE_TAG,
): string {
    const value = Number(hours);

    if (value < 1) {
        return formatNumber(Math.round(value * 60), locale, {
            style: 'unit',
            unit: 'minute',
            unitDisplay: 'long',
        });
    }

    return formatNumber(value, locale, {
        style: 'unit',
        unit: 'hour',
        unitDisplay: 'long',
    });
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
