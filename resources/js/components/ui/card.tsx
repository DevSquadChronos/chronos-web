import * as React from 'react';

import { cn } from '@/lib/utils';

function Card({ className, ...props }: React.ComponentProps<'div'>) {
    return <div className={cn('card bg-base-100 shadow-sm', className)} {...props} />;
}

function CardHeader({ className, ...props }: React.ComponentProps<'div'>) {
    return <div className={cn('card-body pb-0', className)} {...props} />;
}

function CardTitle({
    className,
    children,
    ...props
}: React.ComponentProps<'h3'>) {
    return (
        <h3 className={cn('card-title', className)} {...props}>
            {children}
        </h3>
    );
}

function CardDescription({ className, ...props }: React.ComponentProps<'p'>) {
    return <p className={cn('text-sm text-base-content/60', className)} {...props} />;
}

function CardContent({ className, ...props }: React.ComponentProps<'div'>) {
    return <div className={cn('card-body', className)} {...props} />;
}

function CardFooter({ className, ...props }: React.ComponentProps<'div'>) {
    return <div className={cn('card-actions justify-end px-6 pb-4', className)} {...props} />;
}

export { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle };
