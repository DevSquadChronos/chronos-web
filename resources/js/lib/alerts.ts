import { router } from '@inertiajs/react';
import { toast } from 'sonner';

export const MESSAGE_MAX = 200;

export const SHEET_VISIT: {
    only: string[];
    preserveState: true;
    preserveScroll: true;
} = {
    only: ['editor', 'formOptions'],
    preserveState: true,
    preserveScroll: true,
};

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

export function appendVariable(message: string, token: string): string {
    const trimmed = message.trimEnd();

    return (trimmed === '' ? token : `${trimmed} ${token}`).slice(
        0,
        MESSAGE_MAX,
    );
}

export function messageAfterTypeChange(
    message: string,
    previousDefault: string,
    nextDefault: string,
): string {
    return message === previousDefault ? nextDefault : message;
}
