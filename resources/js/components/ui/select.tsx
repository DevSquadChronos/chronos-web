import { ChevronDownIcon } from 'lucide-react';
import * as React from 'react';

import { cn } from '@/lib/utils';

type SelectContextValue = { value?: string; onValueChange?: (val: string) => void };
const SelectContext = React.createContext<SelectContextValue>({});

function Select({ children, value, onValueChange, defaultValue: _defaultValue, open: _open, onOpenChange: _onOpenChange }: Readonly<{ children: React.ReactNode; value?: string; defaultValue?: string; onValueChange?: (val: string) => void; open?: boolean; onOpenChange?: (open: boolean) => void }>) {
    const contextValue = React.useMemo(
        () => ({ value, onValueChange }),
        [value, onValueChange],
    );

    return <SelectContext.Provider value={contextValue}>{children}</SelectContext.Provider>;
}

function SelectTrigger({ children, className, ...props }: Readonly<React.ComponentProps<'button'>>) {
    return (
        <button type="button" className={cn('btn btn-outline w-full justify-between font-normal', className)} {...props}>
            {children}
            <ChevronDownIcon className="h-4 w-4 opacity-50" />
        </button>
    );
}

function SelectValue({ placeholder, className }: Readonly<{ placeholder?: string; className?: string }>) {
    const { value } = React.useContext(SelectContext);
    return <span className={cn('truncate', className)}>{value || placeholder}</span>;
}

function SelectContent({ children, className, ...props }: Readonly<React.ComponentProps<'ul'>>) {
    return (
        <ul className={cn('dropdown-content menu rounded-box bg-base-100 z-50 w-full p-1 shadow-lg', className)} {...props}>
            {children}
        </ul>
    );
}

function SelectGroup({ children, ...props }: Readonly<React.ComponentProps<'div'>>) {
    return <div {...props}>{children}</div>;
}

function SelectLabel({ children, className, ...props }: Readonly<React.ComponentProps<'li'>>) {
    return <li className={cn('menu-title', className)} {...props}>{children}</li>;
}

function SelectItem({ children, className, value, ...props }: Readonly<React.ComponentProps<'li'> & { value: string }>) {
    const { onValueChange } = React.useContext(SelectContext);
    return (
        <li className={className} {...props}>
            <button type="button" onClick={() => onValueChange?.(value)}>
                {children}
            </button>
        </li>
    );
}

function SelectSeparator({ className, ...props }: Readonly<React.ComponentProps<'li'>>) {
    return <li className={cn('divider my-0', className)} {...props} />;
}

function SelectScrollUpButton({ className, ...props }: Readonly<React.ComponentProps<'div'>>) {
    return <div className={cn('hidden', className)} {...props} />;
}

function SelectScrollDownButton({ className, ...props }: Readonly<React.ComponentProps<'div'>>) {
    return <div className={cn('hidden', className)} {...props} />;
}

export {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectLabel,
    SelectScrollDownButton,
    SelectScrollUpButton,
    SelectSeparator,
    SelectTrigger,
    SelectValue,
};
