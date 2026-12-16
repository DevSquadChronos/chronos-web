import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type TeamTagTone = 'ok' | 'warn' | 'bad' | 'mute';

const TAG_TONES: Readonly<Record<TeamTagTone, string>> = {
    ok: 'text-(--lp-ok) bg-[color-mix(in_srgb,var(--lp-ok)_12%,transparent)]',
    warn: 'text-(--lp-warn) bg-[color-mix(in_srgb,var(--lp-warn)_14%,transparent)]',
    bad: 'text-(--lp-danger) bg-[color-mix(in_srgb,var(--lp-danger)_12%,transparent)]',
    mute: 'text-(--lp-ink-3) bg-(--lp-surface-2)',
};

/** A status tag in the static team illustrations. */
export function TeamTag({
    tone,
    children,
}: {
    readonly tone: TeamTagTone;
    readonly children: ReactNode;
}) {
    return (
        <span
            className={cn(
                'justify-self-end rounded-md px-[9px] py-[3px] text-xs font-bold whitespace-nowrap',
                TAG_TONES[tone],
            )}
        >
            {children}
        </span>
    );
}

/** A titled illustration card, labelled for screen readers as what it depicts. */
export function TeamPanel({
    label,
    title,
    note,
    className,
    children,
}: {
    readonly label: string;
    readonly title?: string;
    readonly note?: string;
    readonly className?: string;
    readonly children: ReactNode;
}) {
    return (
        <figure
            aria-label={label}
            className={cn(
                'm-0 min-w-0 rounded-(--lp-r-lg) border border-(--lp-line) bg-(--lp-surface) p-[clamp(16px,2.4vw,26px)]',
                className,
            )}
        >
            {title !== undefined && (
                <div className="mb-3.5 flex flex-wrap items-center justify-between gap-3">
                    <strong className="text-[17px] tracking-[-0.02em]">
                        {title}
                    </strong>
                    <span className="text-[13px] text-(--lp-ink-3)">
                        {note}
                    </span>
                </div>
            )}
            {children}
        </figure>
    );
}

/** A label and value row with a top rule. */
export function TeamRow({ children }: { readonly children: ReactNode }) {
    return (
        <li className="flex flex-wrap items-center justify-between gap-3 border-t border-(--lp-line) py-2.5 text-[14.5px]">
            {children}
        </li>
    );
}
