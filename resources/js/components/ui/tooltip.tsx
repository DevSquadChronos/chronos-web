import * as React from 'react';

import { cn } from '@/lib/utils';

function TooltipProvider({
    children,
    delayDuration: _delayDuration,
}: Readonly<{ children: React.ReactNode; delayDuration?: number }>) {
    return <>{children}</>;
}

function Tooltip({
    children,
    open: _open,
    defaultOpen: _defaultOpen,
    onOpenChange: _onOpenChange,
}: Readonly<{
    children: React.ReactNode;
    open?: boolean;
    defaultOpen?: boolean;
    onOpenChange?: (open: boolean) => void;
}>) {
    return <>{children}</>;
}

function TooltipTrigger({ children, asChild: _asChild, className, ...props }: Readonly<React.ComponentProps<'span'> & { asChild?: boolean }>) {
    return <span className={cn('inline-flex', className)} {...props}>{children}</span>;
}

function TooltipContent({ children, className, side: _side, ...props }: Readonly<React.ComponentProps<'div'> & { side?: string }>) {
    return (
        <div className={cn('tooltip-content hidden', className)} {...props}>
            {children}
        </div>
    );
}

export { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger };
