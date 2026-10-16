import { Link } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

type Props = ComponentProps<typeof Link>;

export default function TextLink({
    className = '',
    children,
    ...props
}: Props) {
    return (
        <Link
            className={cn(
                'font-semibold text-auth-brand-text no-underline underline-offset-4 transition-colors duration-300 ease-out hover:underline',
                className,
            )}
            {...props}
        >
            {children}
        </Link>
    );
}
