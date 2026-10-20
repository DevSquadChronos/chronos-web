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
                framed && 'rounded-2xl border border-dashed border-dash-border',
            )}
        >
            <div
                className={cn(
                    'flex size-12 items-center justify-center rounded-full',
                    tone === 'first-run'
                        ? 'bg-dash-tint text-dash-brand-text'
                        : 'bg-dash-sunken text-dash-text-3',
                )}
            >
                <Icon className="size-6" aria-hidden="true" />
            </div>

            <div className="flex max-w-[360px] flex-col gap-1">
                <p className="text-base font-bold text-dash-text">{title}</p>
                {body === undefined ? null : (
                    <p className="text-sm font-medium text-dash-text-3">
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

export function NothingToShowYet() {
    return (
        <SectionEmptyState
            icon={Clock}
            title="Nothing to show yet"
            body="This fills in once time is tracked in the period."
        />
    );
}
