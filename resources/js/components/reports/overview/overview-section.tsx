import type { ReactNode } from 'react';

type Props = {
    readonly title: string;
    readonly subtitle: string;
    readonly action: ReactNode;
    readonly children: ReactNode;
};

export default function OverviewSection({
    title,
    subtitle,
    action,
    children,
}: Props) {
    return (
        <section className="flex flex-col gap-3">
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div className="flex min-w-0 flex-col gap-0.5">
                    <h2 className="text-xl/[1.2] font-extrabold tracking-[-0.02em] text-foreground">
                        {title}
                    </h2>
                    <p className="text-sm/5 font-medium text-body">
                        {subtitle}
                    </p>
                </div>
                {action}
            </div>
            {children}
        </section>
    );
}
