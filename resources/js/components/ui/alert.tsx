import * as React from 'react';

import { cn } from '@/lib/utils';

type Variant = 'default' | 'destructive' | 'success' | 'warning' | 'info';

const variantClasses: Record<Variant, string> = {
    default: 'alert',
    destructive: 'alert alert-error',
    success: 'alert alert-success',
    warning: 'alert alert-warning',
    info: 'alert alert-info',
};

type AlertProps = React.ComponentProps<'div'> & { variant?: Variant };

function Alert({ className, variant = 'default', ...props }: AlertProps) {
    return <div role="alert" className={cn(variantClasses[variant], className)} {...props} />;
}

function AlertTitle({
    className,
    children,
    ...props
}: React.ComponentProps<'h5'>) {
    return (
        <h5 className={cn('font-bold', className)} {...props}>
            {children}
        </h5>
    );
}

function AlertDescription({ className, ...props }: React.ComponentProps<'p'>) {
    return <p className={cn('text-sm', className)} {...props} />;
}

export { Alert, AlertDescription, AlertTitle };
