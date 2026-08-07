import * as React from 'react';

import { cn } from '@/lib/utils';

function Label({
    className,
    htmlFor,
    ...props
}: Readonly<React.ComponentProps<'label'>>) {
    return (
        <label
            htmlFor={htmlFor}
            className={cn('label label-text font-medium', className)}
            {...props}
        />
    );
}

export { Label };
