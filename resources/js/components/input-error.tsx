import { CircleAlert } from 'lucide-react';
import type { HTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

export default function InputError({
    message,
    className = '',
    ...props
}: HTMLAttributes<HTMLParagraphElement> & {
    readonly message?: string;
}) {
    if (!message) {
        return null;
    }

    return (
        <p
            {...props}
            className={cn(
                'flex items-center gap-1.5 pl-[18px] text-[13px] text-destructive',
                className,
            )}
        >
            <CircleAlert aria-hidden className="size-4 shrink-0" />
            {message}
        </p>
    );
}
