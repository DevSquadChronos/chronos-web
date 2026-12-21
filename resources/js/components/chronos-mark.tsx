import type { CSSProperties } from 'react';
import chronosMark from '@/images/chronos-mark.png';
import { cn } from '@/lib/utils';

const MARK_MASK = `url(${chronosMark}) center / contain no-repeat`;

type MarkProps = {
    readonly className?: string;
    /** `mask` paints the logo as a CSS mask (Tailwind background classes fill it); `landing` uses the `lp-mark` CSS-variable mask. */
    readonly variant?: 'mask' | 'landing';
    readonly ariaHidden?: boolean;
};

/** The Chronos logo shape. The caller supplies size, aspect ratio and fill via `className`. */
export function ChronosMark({
    className,
    variant = 'mask',
    ariaHidden = false,
}: Readonly<MarkProps>) {
    if (variant === 'landing') {
        return (
            <span
                aria-hidden={ariaHidden || undefined}
                className={cn('lp-mark', className)}
                style={
                    {
                        '--lp-mark-image': `url(${chronosMark})`,
                    } as CSSProperties
                }
            />
        );
    }

    return (
        <span
            aria-hidden={ariaHidden || undefined}
            className={cn('block', className)}
            style={{ mask: MARK_MASK, WebkitMask: MARK_MASK }}
        />
    );
}

type LockupProps = {
    /** Full root classes (layout, gap, perspective, ...). */
    readonly className?: string;
    readonly markClassName?: string;
    readonly textClassName?: string;
    readonly markVariant?: 'mask' | 'landing';
    /** When set, the root is `role="img"` with this label (the silver lockups use "Chronos"). */
    readonly label?: string;
    readonly markAriaHidden?: boolean;
};

/** The mark followed by the "Chronos" wordmark. */
export function ChronosLockup({
    className,
    markClassName,
    textClassName,
    markVariant = 'mask',
    label,
    markAriaHidden = false,
}: Readonly<LockupProps>) {
    return (
        <span
            role={label === undefined ? undefined : 'img'}
            aria-label={label}
            className={className}
        >
            <ChronosMark
                variant={markVariant}
                className={markClassName}
                ariaHidden={markAriaHidden}
            />
            <span className={textClassName}>Chronos</span>
        </span>
    );
}
