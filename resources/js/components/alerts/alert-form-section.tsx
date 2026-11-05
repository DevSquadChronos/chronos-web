import type { ReactNode } from 'react';

type Props = {
    readonly title: string;
    readonly description?: string;
    readonly action?: ReactNode;
    readonly children: ReactNode;
};

export default function AlertFormSection({
    title,
    description,
    action,
    children,
}: Props) {
    return (
        <section className="flex flex-col gap-4">
            <div className="flex items-start gap-3">
                <div className="flex min-w-0 flex-col gap-0.5">
                    <h3 className="text-sm/5 font-bold text-foreground">
                        {title}
                    </h3>
                    {description && (
                        <p className="text-[13px]/[18px] font-medium text-pretty text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
                {action && <div className="ms-auto shrink-0">{action}</div>}
            </div>
            {children}
        </section>
    );
}
