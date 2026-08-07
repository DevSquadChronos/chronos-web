import * as React from 'react';

import { cn } from '@/lib/utils';

type ToggleGroupContextValue = { value?: string | string[]; onValueChange?: (value: string) => void };
const ToggleGroupContext = React.createContext<ToggleGroupContextValue>({});

function ToggleGroup({ children, className, value, onValueChange, type: _type, variant: _variant, size: _size, ...props }: Readonly<React.ComponentProps<'div'> & { value?: string | string[]; onValueChange?: (value: string) => void; type?: string; variant?: string; size?: string }>) {
    const contextValue = React.useMemo(
        () => ({ value, onValueChange }),
        [value, onValueChange],
    );

    return (
        <ToggleGroupContext.Provider value={contextValue}>
            <div className={cn('inline-flex gap-1', className)} {...props}>{children}</div>
        </ToggleGroupContext.Provider>
    );
}

function ToggleGroupItem({ children, className, value, ...props }: Readonly<React.ComponentProps<'button'> & { value?: string }>) {
    const ctx = React.useContext(ToggleGroupContext);
    const isActive = Array.isArray(ctx.value) ? ctx.value.includes(value ?? '') : ctx.value === value;
    return (
        <button
            type="button"
            className={cn('btn btn-ghost btn-sm', isActive && 'btn-active', className)}
            onClick={() => value && ctx.onValueChange?.(value)}
            {...props}
        >
            {children}
        </button>
    );
}

export { ToggleGroup, ToggleGroupItem };
