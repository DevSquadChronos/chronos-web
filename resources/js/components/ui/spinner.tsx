import * as React from 'react';

import { cn } from '@/lib/utils';

function Spinner({ className }: { readonly className?: string }) {
    return <span className={cn('loading loading-spinner loading-sm', className)} />;
}

export { Spinner };
