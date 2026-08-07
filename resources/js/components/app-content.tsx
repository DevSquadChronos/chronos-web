import type { HTMLAttributes, ReactNode } from 'react';

import { cn } from '@/lib/utils';
import type { AppVariant } from '@/types';

type Props = HTMLAttributes<HTMLDivElement> & {
    variant?: AppVariant;
    children?: ReactNode;
};

export function AppContent({
    variant = 'sidebar',
    children,
    className,
    ...props
}: Props) {
    if (variant === 'sidebar') {
        return (
            <div className={cn('flex flex-1 flex-col', className)} {...props}>
                {children}
            </div>
        );
    }

    return (
        <div
            className={cn(
                'mx-auto flex h-full w-full max-w-7xl flex-1 flex-col gap-4 rounded-xl',
                className,
            )}
            {...props}
        >
            {children}
        </div>
    );
}
