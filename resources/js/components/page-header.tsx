import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export function PageTitle({
    children,
    className,
}: {
    readonly children: ReactNode;
    readonly className?: string;
}) {
    return (
        <h1
            className={cn(
                'text-3xl/9 font-extrabold tracking-[-0.025em] wrap-anywhere text-foreground',
                className,
            )}
        >
            {children}
        </h1>
    );
}

export default function PageHeader({
    title,
    titleClassName,
    description,
    badges,
    actions,
}: {
    readonly title: ReactNode;
    readonly titleClassName?: string;
    readonly description?: ReactNode;
    readonly badges?: ReactNode;
    readonly actions?: ReactNode;
}) {
    return (
        <header className="flex flex-wrap items-start justify-between gap-4">
            <div className="flex min-w-0 flex-col gap-1">
                <div className="flex flex-wrap items-center gap-2">
                    <PageTitle className={titleClassName}>{title}</PageTitle>
                    {badges}
                </div>
                {description ? (
                    <p className="text-sm/5 font-medium text-pretty wrap-anywhere text-muted-foreground">
                        {description}
                    </p>
                ) : null}
            </div>
            {actions ? (
                <div className="ms-auto flex flex-wrap items-center gap-2">
                    {actions}
                </div>
            ) : null}
        </header>
    );
}
