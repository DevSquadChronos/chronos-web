import * as React from 'react';

import { cn } from '@/lib/utils';

type Variant = 'default' | 'secondary' | 'destructive' | 'outline' | 'success' | 'warning';

const variantClasses: Record<Variant, string> = {
    default: 'badge badge-primary',
    secondary: 'badge badge-secondary',
    destructive: 'badge badge-error',
    outline: 'badge badge-outline',
    success: 'badge badge-success',
    warning: 'badge badge-warning',
};

type BadgeProps = React.ComponentProps<'span'> & {
    variant?: Variant;
};

function Badge({ className, variant = 'default', ...props }: BadgeProps) {
    return (
        <span className={cn(variantClasses[variant], className)} {...props} />
    );
}

export { Badge };
