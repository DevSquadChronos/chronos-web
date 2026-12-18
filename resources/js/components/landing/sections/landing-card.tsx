import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type LandingCardProps = {
    /** `figure` for an illustration, labelled for screen readers by `label`. */
    readonly as?: 'div' | 'figure';
    readonly label?: string;
    readonly className?: string;
    readonly children: ReactNode;
};

/** The rounded, bordered surface the section illustrations sit on. */
export default function LandingCard({
    as: Element = 'div',
    label,
    className,
    children,
}: LandingCardProps) {
    return (
        <Element
            aria-label={label}
            className={cn(
                'm-0 min-w-0 rounded-(--lp-r-lg) border border-(--lp-line) bg-(--lp-surface) p-[clamp(16px,2.4vw,26px)]',
                className,
            )}
        >
            {children}
        </Element>
    );
}
