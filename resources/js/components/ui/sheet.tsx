import { Slot } from '@radix-ui/react-slot';
import * as React from 'react';

import { cn } from '@/lib/utils';

type SheetContextValue = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

const SheetContext = React.createContext<SheetContextValue>({
    open: false,
    onOpenChange: () => {},
});

function Sheet({
    children,
    open,
    onOpenChange,
}: Readonly<{
    children: React.ReactNode;
    open?: boolean;
    onOpenChange?: (open: boolean) => void;
}>) {
    const [internalOpen, setInternalOpen] = React.useState(false);
    const isOpen = open ?? internalOpen;
    const setOpen = React.useCallback(
        (val: boolean) => {
            setInternalOpen(val);
            onOpenChange?.(val);
        },
        [onOpenChange],
    );

    const contextValue = React.useMemo(
        () => ({ open: isOpen, onOpenChange: setOpen }),
        [isOpen, setOpen],
    );

    return (
        <SheetContext.Provider value={contextValue}>
            {children}
        </SheetContext.Provider>
    );
}

function SheetTrigger({
    children,
    asChild = false,
    className,
    ...props
}: Readonly<React.ComponentProps<'button'> & { asChild?: boolean }>) {
    const { onOpenChange } = React.useContext(SheetContext);
    const Comp = asChild ? Slot : 'button';
    return (
        <Comp
            type="button"
            className={cn(!asChild && 'inline-flex', className)}
            onClick={() => onOpenChange(true)}
            {...props}
        >
            {children}
        </Comp>
    );
}

const slideOut: Record<string, string> = {
    left: '-translate-x-full',
    right: 'translate-x-full',
    top: '-translate-y-full',
    bottom: 'translate-y-full',
};

const sideClasses: Record<string, string> = {
    left: 'inset-y-0 left-0 w-96 max-w-full h-full',
    right: 'inset-y-0 right-0 w-96 max-w-full h-full',
    top: 'inset-x-0 top-0 w-full',
    bottom: 'inset-x-0 bottom-0 w-full',
};

function SheetContent({
    children,
    className,
    side = 'right',
    ...props
}: Readonly<
    React.ComponentProps<'div'> & {
        side?: 'left' | 'right' | 'top' | 'bottom';
    }
>) {
    const { open, onOpenChange } = React.useContext(SheetContext);

    return (
        <div inert={!open} className="fixed inset-0 z-50">
            <button
                type="button"
                aria-label="Close"
                className={cn(
                    'absolute inset-0 cursor-default border-0 bg-black/50 p-0 transition-opacity duration-200',
                    open ? 'opacity-100' : 'opacity-0',
                )}
                onClick={() => onOpenChange(false)}
            />
            <div
                className={cn(
                    'absolute z-50 flex flex-col bg-base-100 shadow-xl',
                    'transition-transform duration-200 ease-in-out',
                    sideClasses[side],
                    open ? 'translate-x-0 translate-y-0' : slideOut[side],
                    className,
                )}
                {...props}
            >
                {children}
            </div>
        </div>
    );
}

function SheetHeader({ className, ...props }: Readonly<React.ComponentProps<'div'>>) {
    return <div className={cn('flex flex-col gap-1 p-4', className)} {...props} />;
}

function SheetFooter({ className, ...props }: Readonly<React.ComponentProps<'div'>>) {
    return <div className={cn('flex flex-col gap-2 p-4', className)} {...props} />;
}

function SheetTitle({
    className,
    children,
    ...props
}: Readonly<React.ComponentProps<'h2'>>) {
    return (
        <h2 className={cn('text-base font-semibold', className)} {...props}>
            {children}
        </h2>
    );
}

function SheetDescription({ className, ...props }: Readonly<React.ComponentProps<'p'>>) {
    return <p className={cn('text-sm text-base-content/60', className)} {...props} />;
}

export { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle, SheetTrigger };
