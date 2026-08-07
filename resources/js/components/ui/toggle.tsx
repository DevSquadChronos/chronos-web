import * as React from 'react';

import { cn } from '@/lib/utils';

type ToggleProps = React.ComponentProps<'button'> & {
    pressed?: boolean;
    onPressedChange?: (pressed: boolean) => void;
    variant?: string;
    size?: string;
    asChild?: boolean;
};

function Toggle({
    children,
    className,
    pressed,
    onPressedChange,
    variant: _variant,
    size: _size,
    asChild: _asChild,
    ...props
}: ToggleProps) {
    return (
        <button
            type="button"
            aria-pressed={pressed}
            onClick={() => onPressedChange?.(!pressed)}
            className={cn('btn btn-ghost btn-sm', pressed && 'btn-active', className)}
            {...props}
        >
            {children}
        </button>
    );
}

const toggleVariants = (_opts?: object) => '';

export { Toggle, toggleVariants };
