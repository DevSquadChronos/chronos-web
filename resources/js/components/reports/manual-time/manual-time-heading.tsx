import type { ReactNode } from 'react';

type Props = {
    readonly title: string;
    readonly description: string;
    readonly action?: ReactNode;
};

export default function ManualTimeHeading({
    title,
    description,
    action,
}: Props) {
    return (
        <div className="flex flex-wrap items-end justify-between gap-4">
            <div className="flex flex-col gap-0.5">
                <h2 className="text-base/6 font-bold text-foreground">
                    {title}
                </h2>
                <p className="text-[13px]/[18px] font-medium text-muted-foreground">
                    {description}
                </p>
            </div>
            {action}
        </div>
    );
}
