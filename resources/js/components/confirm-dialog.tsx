import type { MouseEvent, ReactNode } from 'react';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Spinner } from '@/components/ui/spinner';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly title: ReactNode;
    readonly description: ReactNode;
    readonly cancelLabel: ReactNode;
    readonly confirmLabel: ReactNode;
    readonly variant?: 'danger';
    readonly processing?: boolean;
    readonly onConfirm: () => void;
    /** Rendered between the description and the footer. */
    readonly children?: ReactNode;
    /** Rendered inside the dialog root, before the content (e.g. an AlertDialogTrigger). */
    readonly trigger?: ReactNode;
    /**
     * Calls preventDefault on confirm so the dialog stays open until the caller closes it.
     * Required (true) for any dialog that closes itself after the request succeeds.
     */
    readonly keepOpenOnConfirm?: boolean;
    /** Defaults to `processing`; delete-organization shows the spinner without disabling, so it passes false. */
    readonly confirmDisabled?: boolean;
    readonly cancelDisabled?: boolean;
    readonly titleClassName?: string;
    readonly confirmTestId?: string;
};

export default function ConfirmDialog({
    open,
    onOpenChange,
    title,
    description,
    cancelLabel,
    confirmLabel,
    variant,
    processing = false,
    onConfirm,
    children,
    trigger,
    keepOpenOnConfirm = false,
    confirmDisabled = processing,
    cancelDisabled,
    titleClassName,
    confirmTestId,
}: Props) {
    function handleConfirm(event: MouseEvent<HTMLButtonElement>) {
        if (keepOpenOnConfirm) {
            event.preventDefault();
        }

        onConfirm();
    }

    return (
        <AlertDialog open={open} onOpenChange={onOpenChange}>
            {trigger}
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle className={titleClassName}>
                        {title}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {description}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                {children}
                <AlertDialogFooter>
                    <AlertDialogCancel disabled={cancelDisabled}>
                        {cancelLabel}
                    </AlertDialogCancel>
                    <AlertDialogAction
                        variant={variant}
                        disabled={confirmDisabled}
                        data-test={confirmTestId}
                        onClick={handleConfirm}
                    >
                        {processing && <Spinner />}
                        {confirmLabel}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
