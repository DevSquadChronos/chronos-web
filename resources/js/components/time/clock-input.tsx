import { useCallback, useEffect, useId, useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { Input } from '@/components/ui/input';
import {
    Popover,
    PopoverAnchor,
    PopoverContent,
} from '@/components/ui/popover';
import { usePortalContainer } from '@/hooks/use-portal-container';
import { maskClock, roundDownToStep } from '@/lib/time-entries';
import { cn } from '@/lib/utils';

const STEP_MINUTES = 5;
const DEFAULT_CLOCK = '09:00';

const CLOCK_OPTIONS: readonly string[] = Array.from(
    { length: (24 * 60) / STEP_MINUTES },
    (_, step) => {
        const minutesIntoDay = step * STEP_MINUTES;
        const hours = String(Math.floor(minutesIntoDay / 60)).padStart(2, '0');
        const minutes = String(minutesIntoDay % 60).padStart(2, '0');

        return `${hours}:${minutes}`;
    },
);

type Props = Readonly<{
    value: string;
    onChange: (value: string) => void;
    ariaLabel: string;
    invalid?: boolean;
    errorId?: string;
    autoFocus?: boolean;
}>;

export default function ClockInput({
    value,
    onChange,
    ariaLabel,
    invalid = false,
    errorId,
    autoFocus = false,
}: Props) {
    const [open, setOpen] = useState(false);
    const [highlighted, setHighlighted] = useState(DEFAULT_CLOCK);
    const inputRef = useRef<HTMLInputElement>(null);
    const listRef = useRef<HTMLUListElement | null>(null);
    const listboxId = useId();
    const portalContainer = usePortalContainer();

    const optionId = (clock: string) => `${listboxId}-${clock}`;

    const openList = () => {
        setHighlighted(roundDownToStep(value, STEP_MINUTES) ?? DEFAULT_CLOCK);
        setOpen(true);
    };

    const select = (clock: string) => {
        onChange(clock);
        setOpen(false);
    };

    const moveHighlight = (offset: number) => {
        const index = CLOCK_OPTIONS.indexOf(highlighted);
        const next = Math.min(
            CLOCK_OPTIONS.length - 1,
            Math.max(0, index + offset),
        );

        setHighlighted(CLOCK_OPTIONS[next]);
    };

    const attachList = useCallback((node: HTMLUListElement | null) => {
        listRef.current = node;

        node?.querySelector('[aria-selected="true"]')?.scrollIntoView({
            block: 'center',
        });
    }, []);

    useEffect(() => {
        if (!open) {
            return;
        }

        listRef.current
            ?.querySelector('[aria-selected="true"]')
            ?.scrollIntoView({ block: 'nearest' });
    }, [open, highlighted]);

    const handleKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();

            if (open) {
                moveHighlight(1);
            } else {
                openList();
            }

            return;
        }

        if (!open) {
            return;
        }

        if (event.key === 'ArrowUp') {
            event.preventDefault();
            moveHighlight(-1);
        } else if (event.key === 'Enter') {
            event.preventDefault();
            select(highlighted);
        } else if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            setOpen(false);
        } else if (event.key === 'Tab') {
            setOpen(false);
        }
    };

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverAnchor asChild>
                <Input
                    ref={inputRef}
                    autoFocus={autoFocus}
                    value={value}
                    onChange={(event) =>
                        onChange(maskClock(event.target.value))
                    }
                    onClick={() => {
                        if (!open) {
                            openList();
                        }
                    }}
                    onKeyDown={handleKeyDown}
                    onBlur={() => setOpen(false)}
                    placeholder="00:00"
                    inputMode="numeric"
                    maxLength={5}
                    autoComplete="off"
                    role="combobox"
                    aria-label={ariaLabel}
                    aria-expanded={open}
                    aria-controls={listboxId}
                    aria-autocomplete="none"
                    aria-activedescendant={
                        open ? optionId(highlighted) : undefined
                    }
                    aria-invalid={invalid}
                    aria-describedby={invalid ? errorId : undefined}
                    className="w-24 text-right"
                />
            </PopoverAnchor>

            <PopoverContent
                container={portalContainer}
                align="start"
                className="w-28 p-1"
                onOpenAutoFocus={(event) => event.preventDefault()}
                onCloseAutoFocus={(event) => event.preventDefault()}
                onInteractOutside={(event) => {
                    if (inputRef.current?.contains(event.target as Node)) {
                        event.preventDefault();
                    }
                }}
            >
                <ul
                    ref={attachList}
                    id={listboxId}
                    role="listbox"
                    aria-label={ariaLabel}
                    className="max-h-64 overflow-y-auto"
                >
                    {CLOCK_OPTIONS.map((clock) => (
                        <li
                            key={clock}
                            id={optionId(clock)}
                            role="option"
                            aria-selected={clock === highlighted}
                            onMouseDown={(event) => event.preventDefault()}
                            onMouseMove={() => setHighlighted(clock)}
                            onClick={() => select(clock)}
                            className={cn(
                                'cursor-default rounded-sm px-2 py-1.5 text-right text-sm tabular-nums',
                                clock === highlighted &&
                                    'bg-accent text-accent-foreground',
                                clock === value && 'font-semibold',
                            )}
                        >
                            {clock}
                        </li>
                    ))}
                </ul>
            </PopoverContent>
        </Popover>
    );
}
