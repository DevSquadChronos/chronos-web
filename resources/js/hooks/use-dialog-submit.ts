import { useForm } from '@inertiajs/react';

type SubmitMethod = 'post' | 'put' | 'patch' | 'delete';

type DialogSubmit = {
    readonly processing: boolean;
    readonly submit: (method: SubmitMethod, url: string) => void;
};

/**
 * Submits an empty Inertia form from a confirmation dialog, keeping the scroll
 * position and closing the dialog once the request succeeds.
 */
export function useDialogSubmit(
    onOpenChange: (open: boolean) => void,
): DialogSubmit {
    const { submit, processing } = useForm();

    return {
        processing,
        submit: (method, url) =>
            submit(method, url, {
                preserveScroll: true,
                onSuccess: () => onOpenChange(false),
            }),
    };
}
