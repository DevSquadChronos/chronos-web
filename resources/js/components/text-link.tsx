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
                'font-medium text-slate-500 no-underline underline-offset-4 transition-colors duration-300 ease-out hover:text-slate-600 hover:underline dark:text-slate-400 dark:hover:text-slate-300',
                className,
            )}
            {...props}
        >
            {children}
        </Link>
    );
}
