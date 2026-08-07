import { ChevronDownIcon } from 'lucide-react';
import * as React from 'react';

import { cn } from '@/lib/utils';

function NavigationMenu({ children, className, ...props }: React.ComponentProps<'nav'>) {
    return <nav className={cn('relative', className)} {...props}>{children}</nav>;
}

function NavigationMenuList({ children, className, ...props }: React.ComponentProps<'ul'>) {
    return <ul className={cn('flex flex-row gap-1', className)} {...props}>{children}</ul>;
}

function NavigationMenuItem({ children, ...props }: React.ComponentProps<'li'>) {
    return <li {...props}>{children}</li>;
}

const navigationMenuTriggerStyle = () => 'btn btn-ghost btn-sm';

function NavigationMenuTrigger({ children, className, ...props }: React.ComponentProps<'button'>) {
    return (
        <button type="button" className={cn(navigationMenuTriggerStyle(), className)} {...props}>
            {children}
            <ChevronDownIcon className="ml-1 h-3 w-3" />
        </button>
    );
}

function NavigationMenuContent({ children, className, ...props }: React.ComponentProps<'div'>) {
    return (
        <div className={cn('absolute top-full left-0 z-50 rounded-box bg-base-100 p-2 shadow-lg', className)} {...props}>
            {children}
        </div>
    );
}

function NavigationMenuLink({ children, className, asChild: _asChild, ...props }: React.ComponentProps<'a'> & { asChild?: boolean }) {
    return <a className={cn('flex items-center gap-2 rounded-md px-3 py-2 text-sm hover:bg-base-200', className)} {...props}>{children}</a>;
}

function NavigationMenuViewport({ className, ...props }: React.ComponentProps<'div'>) {
    return <div className={cn('absolute top-full left-0', className)} {...props} />;
}

function NavigationMenuIndicator({ className, ...props }: React.ComponentProps<'div'>) {
    return <div className={cn('absolute bottom-0', className)} {...props} />;
}

export {
    NavigationMenu,
    NavigationMenuContent,
    NavigationMenuIndicator,
    NavigationMenuItem,
    NavigationMenuLink,
    NavigationMenuList,
    NavigationMenuTrigger,
    NavigationMenuViewport,
    navigationMenuTriggerStyle,
};
