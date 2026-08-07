import * as React from 'react';
import { createPortal } from 'react-dom';

import { cn } from '@/lib/utils';

type DropdownMenuContextValue = {
    open: boolean;
    setOpen: (open: boolean) => void;
    triggerRef: React.RefObject<HTMLDivElement | null>;
    contentRef: React.RefObject<HTMLUListElement | null>;
};

const DropdownMenuContext = React.createContext<DropdownMenuContextValue>({
    open: false,
    setOpen: () => {},
    triggerRef: { current: null },
    contentRef: { current: null },
});

function DropdownMenu({
    children,
    open: controlledOpen,
    onOpenChange,
}: {
    readonly children: React.ReactNode;
    readonly open?: boolean;
    readonly onOpenChange?: (open: boolean) => void;
}) {
    const [internalOpen, setInternalOpen] = React.useState(false);
    const open = controlledOpen ?? internalOpen;
    const setOpen = React.useCallback(
        (val: boolean) => {
            setInternalOpen(val);
            onOpenChange?.(val);
        },
        [onOpenChange],
    );
    const triggerRef = React.useRef<HTMLDivElement>(null);
    const contentRef = React.useRef<HTMLUListElement>(null);

    React.useEffect(() => {
        if (!open) return;
        function handleMouseDown(e: MouseEvent) {
            const target = e.target as Node;
            const inTrigger = triggerRef.current?.contains(target);
            const inContent = contentRef.current?.contains(target);
            if (!inTrigger && !inContent) {
                setOpen(false);
            }
        }

        document.addEventListener('mousedown', handleMouseDown);

        return () => document.removeEventListener('mousedown', handleMouseDown);
    }, [open]);

    const contextValue = React.useMemo(
        () => ({ open, setOpen, triggerRef, contentRef }),
        [open, setOpen],
    );

    return (
        <DropdownMenuContext.Provider value={contextValue}>
            <div ref={triggerRef} className="relative inline-block">{children}</div>
        </DropdownMenuContext.Provider>
    );
}

function DropdownMenuTrigger({
    children,
    asChild: _asChild,
    className,
    ...props
}: Readonly<React.ComponentProps<'div'> & { asChild?: boolean }>) {
    const { setOpen, open } = React.useContext(DropdownMenuContext);
    return (
        <div
            role="button"
            tabIndex={0}
            aria-haspopup="menu"
            aria-expanded={open}
            className={cn('cursor-pointer', className)}
            onClick={() => setOpen(!open)}
            onKeyDown={(e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    setOpen(!open);
                }
            }}
            {...props}
        >
            {children}
        </div>
    );
}

function DropdownMenuContent({
    children,
    className,
    align = 'end',
    side: _side,
    sideOffset = 4,
    ...props
}: Readonly<
    React.ComponentProps<'ul'> & {
        align?: 'start' | 'end';
        side?: string;
        sideOffset?: number;
    }
>) {
    const { open, setOpen, triggerRef, contentRef } = React.useContext(DropdownMenuContext);
    const [coords, setCoords] = React.useState({ top: 0, left: 0 });

    React.useEffect(() => {
        if (!open || !triggerRef.current) return;
        const rect = triggerRef.current.getBoundingClientRect();
        setCoords({
            top: rect.bottom + sideOffset + window.scrollY,
            left: align === 'end' ? rect.right + window.scrollX : rect.left + window.scrollX,
        });
    }, [open, align, sideOffset]);

    if (!open) return null;

    return createPortal(
        <ul
            ref={contentRef}
            role="menu"
            className={cn('menu rounded-box bg-base-100 fixed z-[9999] min-w-40 p-1 shadow-md ring-1 ring-black/5', className)}
            style={{
                top: coords.top,
                left: coords.left,
                transform: align === 'end' ? 'translateX(-100%)' : undefined,
            }}
            onClick={() => setOpen(false)}
            onKeyDown={(e) => {
                if (e.key === 'Escape') {
                    setOpen(false);
                }
            }}
            {...props}
        >
            {children}
        </ul>,
        document.body,
    );
}

function DropdownMenuGroup({ children, className, ...props }: Readonly<React.ComponentProps<'div'>>) {
    return <div className={className} {...props}>{children}</div>;
}

function DropdownMenuLabel({ children, className, ...props }: Readonly<React.ComponentProps<'li'>>) {
    return <li className={cn('menu-title', className)} {...props}>{children}</li>;
}

function DropdownMenuItem({
    children,
    className,
    asChild: _asChild,
    inset: _inset,
    ...props
}: Readonly<
    React.ComponentProps<'li'> & { asChild?: boolean; inset?: boolean }
>) {
    return (
        <li className={className} {...props}>
            {_asChild ? (
                children
            ) : (
                <button type="button">{children}</button>
            )}
        </li>
    );
}

function DropdownMenuSeparator({ className, ...props }: Readonly<React.ComponentProps<'li'>>) {
    return <li className={cn('divider my-0', className)} {...props} />;
}

function DropdownMenuSub({
    children,
}: {
    readonly children: React.ReactNode;
}) {
    return <>{children}</>;
}

function DropdownMenuSubTrigger({ children, className, ...props }: Readonly<React.ComponentProps<'li'>>) {
    return <li className={className} {...props}><button type="button">{children}</button></li>;
}

function DropdownMenuSubContent({ children, className, ...props }: Readonly<React.ComponentProps<'ul'>>) {
    return <ul className={cn('dropdown-content menu rounded-box bg-base-100 z-50 p-1 shadow-lg', className)} {...props}>{children}</ul>;
}

function DropdownMenuCheckboxItem({ children, className, checked: _checked, ...props }: Readonly<React.ComponentProps<'li'> & { checked?: boolean }>) {
    return <li className={className} {...props}><button type="button">{children}</button></li>;
}

function DropdownMenuRadioGroup({
    children,
}: {
    readonly children: React.ReactNode;
}) {
    return <>{children}</>;
}

function DropdownMenuRadioItem({ children, className, ...props }: Readonly<React.ComponentProps<'li'>>) {
    return <li className={className} {...props}><button type="button">{children}</button></li>;
}

export {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuSub,
    DropdownMenuSubContent,
    DropdownMenuSubTrigger,
    DropdownMenuTrigger,
};
