import type { HTMLAttributes, ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type SegmentedOption<T extends string> = {
    readonly value: T;
    readonly content: ReactNode;
    readonly title?: string;
    readonly ariaLabel?: string;
    /** Extra classes for this segment, always applied (e.g. CSS-driven active styles). */
    readonly className?: string;
};

type Props<T extends string> = Omit<
    HTMLAttributes<HTMLElement>,
    'onChange' | 'onSelect' | 'children'
> & {
    readonly options: readonly SegmentedOption<T>[];
    /** The selected value. When set, segments expose `aria-pressed` and get `activeClassName` when selected. */
    readonly value?: T;
    readonly onSelect: (value: T) => void;
    readonly as?: 'div' | 'fieldset';
    readonly disabled?: boolean;
    /** Classes shared by every segment. */
    readonly itemClassName?: string;
    /** Classes added to the selected segment. */
    readonly activeClassName?: string;
};

export default function SegmentedControl<T extends string>({
    options,
    value,
    onSelect,
    as: Root = 'div',
    disabled,
    itemClassName,
    activeClassName,
    ...rootProps
}: Readonly<Props<T>>) {
    return (
        <Root {...rootProps}>
            {options.map((option) => {
                const isActive = value !== undefined && option.value === value;

                return (
                    <button
                        key={option.value}
                        type="button"
                        title={option.title}
                        aria-label={option.ariaLabel}
                        aria-pressed={
                            value === undefined ? undefined : isActive
                        }
                        disabled={disabled}
                        onClick={() => onSelect(option.value)}
                        className={cn(
                            itemClassName,
                            option.className,
                            isActive && activeClassName,
                        )}
                    >
                        {option.content}
                    </button>
                );
            })}
        </Root>
    );
}
