import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** `surface` on the page's light/dark surfaces, `object` on the always-dark panels. */
export type ChipTone = 'surface' | 'object';

const CHIP_TONES: Readonly<Record<ChipTone, string>> = {
    surface: 'bg-(--lp-surface-2) text-(--lp-ink-2)',
    object: 'bg-[rgba(241,235,248,.1)] text-(--lp-obj-ink)',
};

/** A wrapping list of chips. */
export function Chips({ children }: { readonly children: ReactNode }) {
    return <ul className="flex flex-wrap gap-1.5">{children}</ul>;
}

/** A short feature label in a `Chips` list. */
export function Chip({
    tone = 'surface',
    children,
}: {
    readonly tone?: ChipTone;
    readonly children: ReactNode;
}) {
    return (
        <li
            className={cn(
                'rounded-md px-2.5 py-1 text-[13px] font-semibold',
                CHIP_TONES[tone],
            )}
        >
            {children}
        </li>
    );
}
