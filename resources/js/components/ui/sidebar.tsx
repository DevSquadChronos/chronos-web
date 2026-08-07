import { Slot } from '@radix-ui/react-slot';
import { Menu } from 'lucide-react';
import * as React from 'react';

import { cn } from '@/lib/utils';

type SidebarContextValue = {
    open: boolean;
    setOpen: (open: boolean) => void;
    toggle: () => void;
    state: 'expanded' | 'collapsed';
};

const SidebarContext = React.createContext<SidebarContextValue>({
    open: true,
    setOpen: () => {},
    toggle: () => {},
    state: 'expanded',
});

export function useSidebar() {
    return React.useContext(SidebarContext);
}

export function SidebarProvider({
    children,
    defaultOpen = true,
}: Readonly<{
    children: React.ReactNode;
    defaultOpen?: boolean;
}>) {
    const [open, setOpen] = React.useState(defaultOpen);
    const toggle = React.useCallback(() => setOpen((prev) => !prev), []);

    const contextValue = React.useMemo(
        () => ({ open, setOpen, toggle, state: open ? ('expanded' as const) : ('collapsed' as const) }),
        [open, toggle],
    );

    return (
        <SidebarContext.Provider value={contextValue}>
            {children}
        </SidebarContext.Provider>
    );
}

export function Sidebar({
    children,
    className,
    collapsible: _collapsible,
    variant: _variant,
}: Readonly<{
    children: React.ReactNode;
    className?: string;
    collapsible?: string;
    variant?: string;
}>) {
    return (
        <aside className={cn('flex h-full w-72 flex-col bg-gray-900', className)}>
            {children}
        </aside>
    );
}

export function SidebarHeader({
    children,
    className,
}: Readonly<{
    children?: React.ReactNode;
    className?: string;
}>) {
    return (
        <div className={cn('flex h-16 shrink-0 items-center px-6', className)}>
            {children}
        </div>
    );
}

export function SidebarContent({
    children,
    className,
}: Readonly<{
    children?: React.ReactNode;
    className?: string;
}>) {
    return (
        <div className={cn('flex-1 overflow-y-auto py-2', className)}>
            {children}
        </div>
    );
}

export function SidebarFooter({
    children,
    className,
}: Readonly<{
    children?: React.ReactNode;
    className?: string;
}>) {
    return (
        <div className={cn('border-t border-gray-700 py-3', className)}>
            {children}
        </div>
    );
}

export function SidebarGroup({
    children,
    className,
    ...props
}: Readonly<React.ComponentProps<'div'>>) {
    return (
        <div className={cn('px-3 py-1', className)} {...props}>
            {children}
        </div>
    );
}

export function SidebarGroupLabel({
    children,
    className,
}: Readonly<{
    children?: React.ReactNode;
    className?: string;
}>) {
    return (
        <div
            className={cn(
                'mb-1 px-2 text-xs font-semibold uppercase tracking-wider text-indigo-200',
                className,
            )}
        >
            {children}
        </div>
    );
}

export function SidebarGroupContent({
    children,
    className,
}: Readonly<{
    children?: React.ReactNode;
    className?: string;
}>) {
    return <div className={className}>{children}</div>;
}

export function SidebarMenu({
    children,
    className,
}: Readonly<{
    children?: React.ReactNode;
    className?: string;
}>) {
    return <ul className={cn('space-y-0.5', className)}>{children}</ul>;
}

export function SidebarMenuItem({
    children,
    className,
}: Readonly<{
    children?: React.ReactNode;
    className?: string;
}>) {
    return <li className={className}>{children}</li>;
}

type SidebarMenuButtonProps = React.ComponentProps<'button'> & {
    asChild?: boolean;
    isActive?: boolean;
    size?: 'default' | 'sm' | 'lg';
    tooltip?: React.ReactNode | { children: React.ReactNode };
};

export function SidebarMenuButton({
    children,
    className,
    asChild = false,
    isActive = false,
    size = 'default',
    tooltip: _tooltip,
    ...props
}: Readonly<SidebarMenuButtonProps>) {
    const Comp = asChild ? Slot : 'button';

    return (
        <Comp
            className={cn(
                'flex w-full items-center gap-3 rounded-md px-2 text-sm font-semibold transition-colors',
                size === 'lg' ? 'py-3' : 'py-2',
                isActive
                    ? 'bg-gray-800 text-white'
                    : 'text-gray-400 hover:bg-gray-800 hover:text-white',
                className,
            )}
            {...props}
        >
            {children}
        </Comp>
    );
}

export function SidebarInset({
    children,
    className,
    ...props
}: Readonly<React.ComponentProps<'div'>>) {
    return (
        <div className={cn('drawer-content flex min-h-screen flex-col', className)} {...props}>
            {children}
        </div>
    );
}

export function SidebarTrigger({ className }: Readonly<{ className?: string }>) {
    const { toggle } = useSidebar();

    return (
        <button
            onClick={toggle}
            className={cn('btn btn-ghost btn-sm btn-square', className)}
            aria-label="Toggle sidebar"
        >
            <Menu className="h-5 w-5" />
        </button>
    );
}
