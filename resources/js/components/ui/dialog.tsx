import { XIcon } from 'lucide-react';
import * as React from 'react';

import { cn } from '@/lib/utils';
import { Button, type ButtonBooleanProps } from '@/components/ui/button';

type DialogButtonProps = ButtonBooleanProps & React.ComponentProps<'button'>;

type DialogContextValue = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

const DialogContext = React.createContext<DialogContextValue>({
    open: false,
    onOpenChange: () => {},
});

type DialogComponent = React.FC<{
    children: React.ReactNode;
    open?: boolean;
    onOpenChange?: (open: boolean) => void;
    defaultOpen?: boolean;
}> & {
    Trigger: typeof DialogTrigger;
    Close: typeof DialogClose;
    Portal: typeof DialogPortal;
    Overlay: typeof DialogOverlay;
    Content: typeof DialogContent;
    Header: typeof DialogHeader;
    Footer: typeof DialogFooter;
    Title: typeof DialogTitle;
    Description: typeof DialogDescription;
};

const Dialog = function Dialog({
    children,
    open: controlledOpen,
    onOpenChange,
    defaultOpen = false,
}: {
    readonly children: React.ReactNode;
    readonly open?: boolean;
    readonly onOpenChange?: (open: boolean) => void;
    readonly defaultOpen?: boolean;
}) {
    const [internalOpen, setInternalOpen] = React.useState(defaultOpen);
    const isOpen = controlledOpen ?? internalOpen;
    const setOpen = (val: boolean) => {
        setInternalOpen(val);
        onOpenChange?.(val);
    };

    return (
        <DialogContext.Provider value={{ open: isOpen, onOpenChange: setOpen }}>
            {children}
        </DialogContext.Provider>
    );
} as DialogComponent;

function DialogTrigger({ onClick, ...props }: Readonly<DialogButtonProps>) {
    const { onOpenChange } = React.useContext(DialogContext);
    return (
        <Button
            type="button"
            onClick={(e: React.MouseEvent<HTMLButtonElement, MouseEvent>) => { onOpenChange(true); onClick?.(e); }}
            {...props}
        />
    );
}

function DialogPortal({
    children,
}: {
    readonly children: React.ReactNode;
}) {
    return <>{children}</>;
}

function DialogClose({
    onClick,
    ghost = true,
    ...props
}: Readonly<DialogButtonProps>) {
    const { onOpenChange } = React.useContext(DialogContext);
    return (
        <Button
            type="button"
            ghost={ghost}
            onClick={(e: React.MouseEvent<HTMLButtonElement, MouseEvent>) => { onOpenChange(false); onClick?.(e); }}
            {...props}
        />
    );
}

function DialogOverlay({
    className,
    ...props
}: Readonly<React.ComponentProps<'button'>>) {
    const { onOpenChange } = React.useContext(DialogContext);
    return (
        <button
            type="button"
            aria-label="Close"
            className={cn(
                'fixed inset-0 z-50 cursor-default border-0 bg-black/50 p-0',
                className,
            )}
            onClick={() => onOpenChange(false)}
            {...props}
        />
    );
}

function DialogContent({
    children,
    className,
    ...props
}: Readonly<React.ComponentProps<'div'>>) {
    const { open, onOpenChange } = React.useContext(DialogContext);

    if (!open) return null;

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center">
            <button
                type="button"
                aria-label="Close"
                className="absolute inset-0 cursor-default border-0 bg-black/50 p-0 transition-opacity duration-200 starting:opacity-0"
                onClick={() => onOpenChange(false)}
            />
            <div
                className={cn(
                    'relative z-50 w-full max-w-lg rounded-xl bg-base-100 p-6 shadow-xl',
                    'transition-all duration-200',
                    'starting:opacity-0 starting:scale-95 starting:translate-y-2',
                    className,
                )}
                {...props}
            >
                <button
                    type="button"
                    onClick={() => onOpenChange(false)}
                    className="btn btn-ghost btn-sm btn-circle absolute top-3 right-3"
                    aria-label="Close"
                >
                    <XIcon className="h-4 w-4" />
                </button>
                {children}
            </div>
        </div>
    );
}

function DialogHeader({
    className,
    ...props
}: Readonly<React.ComponentProps<'div'>>) {
    return <div className={cn('mb-4 flex flex-col gap-1', className)} {...props} />;
}

function DialogFooter({
    className,
    ...props
}: Readonly<React.ComponentProps<'div'>>) {
    return (
        <div
            className={cn('mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end', className)}
            {...props}
        />
    );
}

function DialogTitle({
    className,
    children,
    ...props
}: Readonly<React.ComponentProps<'h2'>>) {
    return (
        <h2 className={cn('text-lg font-semibold', className)} {...props}>
            {children}
        </h2>
    );
}

function DialogDescription({
    className,
    ...props
}: Readonly<React.ComponentProps<'p'>>) {
    return <p className={cn('text-sm text-base-content/60', className)} {...props} />;
}

Dialog.Trigger = DialogTrigger;
Dialog.Close = DialogClose;
Dialog.Portal = DialogPortal;
Dialog.Overlay = DialogOverlay;
Dialog.Content = DialogContent;
Dialog.Header = DialogHeader;
Dialog.Footer = DialogFooter;
Dialog.Title = DialogTitle;
Dialog.Description = DialogDescription;

export { Dialog };
