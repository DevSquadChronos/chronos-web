import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

type Props = {
    readonly icon: LucideIcon;
    readonly title: string;
    readonly body?: string;
    readonly action?: ReactNode;
};

export default function SectionEmptyState({
    icon: Icon,
    title,
    body,
    action,
}: Props) {
    return (
        <div className="flex flex-1 flex-col items-center justify-center gap-3 py-10 text-center">
            <div className="flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                <Icon className="size-6" />
            </div>

            <div>
                <p className="font-semibold">{title}</p>
                {body === undefined ? null : (
                    <p className="text-sm text-muted-foreground">{body}</p>
                )}
            </div>

            {action}
        </div>
    );
}
