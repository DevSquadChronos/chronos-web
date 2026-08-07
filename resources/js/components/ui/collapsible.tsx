import * as React from 'react';

function Collapsible({ children, open, onOpenChange: _onOpenChange, defaultOpen: _defaultOpen, ...props }: React.ComponentProps<'div'> & { open?: boolean; onOpenChange?: (open: boolean) => void; defaultOpen?: boolean }) {
    return <div {...props}>{children}</div>;
}

function CollapsibleTrigger({ children, asChild: _asChild, ...props }: React.ComponentProps<'button'> & { asChild?: boolean }) {
    return <button type="button" {...props}>{children}</button>;
}

function CollapsibleContent({ children, ...props }: React.ComponentProps<'div'>) {
    return <div {...props}>{children}</div>;
}

export { Collapsible, CollapsibleContent, CollapsibleTrigger };
