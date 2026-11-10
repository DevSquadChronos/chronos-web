import type { ReactNode } from 'react';

export function PageTitle({ children }: { readonly children: string }) {
    return (
        <h1 className="text-3xl/9 font-extrabold tracking-[-0.025em] break-words text-foreground">
            {children}
        </h1>
    );
}

export default function PageHeader({
    title,
    description,
    badges,
    actions,
}: {
    readonly title: string;
    readonly description?: ReactNode;
    readonly badges?: ReactNode;
    readonly actions?: ReactNode;
}) {
    return (
        <header className="flex flex-wrap items-start justify-between gap-4">
            <div className="flex min-w-0 flex-col gap-1">
                <div className="flex flex-wrap items-center gap-2">
                    <PageTitle>{title}</PageTitle>
                    {badges}
                </div>
                {description ? (
                    <p className="text-sm/5 font-medium text-pretty text-muted-foreground">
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
