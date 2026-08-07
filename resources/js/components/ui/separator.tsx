import * as React from 'react';

import { cn } from '@/lib/utils';

function Separator({
    className,
    orientation = 'horizontal',
    decorative: _decorative,
    ...props
}: Readonly<
    React.ComponentProps<'hr'> & {
        orientation?: 'horizontal' | 'vertical';
        decorative?: boolean;
    }
>) {
    return (
        <hr
            className={cn(
                orientation === 'horizontal' ? 'divider my-1' : 'divider divider-horizontal mx-1',
                className,
            )}
            {...props}
        />
    );
}

export { Separator };
