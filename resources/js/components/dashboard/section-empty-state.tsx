import { Clock } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type Props = {
    readonly icon: LucideIcon;
    readonly title: string;
    readonly body?: string;
    readonly tone?: 'first-run' | 'no-results';
    readonly framed?: boolean;
    readonly action?: ReactNode;
};

export default function SectionEmptyState({
    icon: Icon,
    title,
    body,
    tone = 'first-run',
    framed = true,
    action,
}: Props) {
    return (
        <div
            className={cn(
                'flex flex-1 flex-col items-center justify-center gap-4 px-6 py-8 text-center',
                framed && 'rounded-2xl border border-dashed border-border',
            )}
        >
            <div
                className={cn(
                    'flex size-12 items-center justify-center rounded-full',
                    tone === 'first-run'
                        ? 'bg-accent text-brand'
                        : 'bg-muted text-muted-foreground',
                )}
            >
                <Icon className="size-6" aria-hidden="true" />
            </div>

            <div className="flex max-w-[360px] flex-col gap-1">
                <p className="text-base font-bold text-foreground">{title}</p>
                {body === undefined ? null : (
                    <p className="text-sm font-medium text-muted-foreground">
                        {body}
                    </p>
                )}
            </div>

            {action === undefined ? null : (
                <div className="flex items-center gap-3">{action}</div>
            )}
        </div>
    );
}

export const TEAM_NOTHING_TO_SHOW_BODY =
    'This fills in once the selected people track time in the period.';

export function NothingToShowYet({
    body = 'This fills in once time is tracked in the period.',
}: {
    readonly body?: string;
}) {
    return (
        <SectionEmptyState
            icon={Clock}
            title="Nothing to show yet"
            body={body}
        />
    );
}
