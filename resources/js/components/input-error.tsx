import { CircleAlert } from 'lucide-react';
import type { HTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

export default function InputError({
    message,
    className = '',
    variant = 'default',
    ...props
}: HTMLAttributes<HTMLParagraphElement> & {
    readonly message?: string;
    readonly variant?: 'default' | 'brand';
}) {
    if (!message) {
        return null;
    }

    if (variant === 'brand') {
        return (
            <p
                {...props}
                className={cn(
                    'flex items-center gap-1.5 pl-[18px] text-[13px] text-auth-danger',
                    className,
                )}
            >
                <CircleAlert aria-hidden className="size-4 shrink-0" />
                {message}
            </p>
        );
    }

    return (
        <p
            {...props}
            className={cn('text-sm text-red-600 dark:text-red-400', className)}
        >
            {message}
        </p>
    );
}
