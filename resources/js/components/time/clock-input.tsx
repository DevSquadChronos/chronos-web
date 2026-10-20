import { useCallback, useEffect, useId, useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { Input } from '@/components/ui/input';
import {
    Popover,
    PopoverAnchor,
    PopoverContent,
} from '@/components/ui/popover';
import { usePortalContainer } from '@/hooks/use-portal-container';
import {
    clockMinutes,
    formatClockValue,
    formatDuration,
    parseClock,
    roundDownToStep,
} from '@/lib/time-entries';
import type { TimeFormat } from '@/lib/time-entries';
import { cn } from '@/lib/utils';

const STEP_MINUTES = 15;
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
    format: TimeFormat;
    suggested?: string;
    anchor?: string;
    invalid?: boolean;
    errorId?: string;
    autoFocus?: boolean;
    disabled?: boolean;
}>;

function displayOf(value: string, format: TimeFormat): string {
    return value === '' ? '' : formatClockValue(value, format);
}

export default function ClockInput({
    value,
    onChange,
    ariaLabel,
    format,
    suggested,
    anchor,
    invalid = false,
    errorId,
    autoFocus = false,
    disabled = false,
}: Props) {
    const [open, setOpen] = useState(false);
    const [highlighted, setHighlighted] = useState(DEFAULT_CLOCK);
    const [text, setText] = useState(() => displayOf(value, format));
    const [focused, setFocused] = useState(false);
    const [previousValue, setPreviousValue] = useState(value);
    const inputRef = useRef<HTMLInputElement>(null);
    const listRef = useRef<HTMLUListElement | null>(null);
    const listboxId = useId();
    const portalContainer = usePortalContainer();

    if (value !== previousValue) {
        setPreviousValue(value);

        if (!focused) {
            setText(displayOf(value, format));
        }
    }

    const unreadable = text.trim() !== '' && parseClock(text) === null;
    const anchorMinutes = anchor === undefined ? null : clockMinutes(anchor);

    const optionId = (clock: string) => `${listboxId}-${clock}`;

    const openList = () => {
        if (disabled) {
            return;
        }

        setHighlighted(
            roundDownToStep(value, STEP_MINUTES) ?? suggested ?? DEFAULT_CLOCK,
        );
        setOpen(true);
    };

    const select = (clock: string) => {
        setText(displayOf(clock, format));
        onChange(clock);
        setOpen(false);
    };

    const type = (next: string) => {
        setText(next);
        onChange(parseClock(next) ?? '');
    };

    const settle = () => {
        const parsed = parseClock(text);

        if (parsed !== null) {
            setText(displayOf(parsed, format));
        }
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
            if (event.key === 'Enter') {
                settle();
            }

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

    const hintFor = (clock: string): string | null => {
        const minutes = clockMinutes(clock);

        if (anchorMinutes === null || minutes === null) {
            return null;
        }

        return minutes > anchorMinutes
            ? `+${formatDuration((minutes - anchorMinutes) * 60)}`
            : null;
    };

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverAnchor asChild>
                <Input
                    ref={inputRef}
                    autoFocus={autoFocus}
                    disabled={disabled}
                    value={text}
                    onChange={(event) => type(event.target.value)}
                    onClick={() => {
                        if (!open) {
                            openList();
                        }
                    }}
                    onKeyDown={handleKeyDown}
                    onFocus={() => setFocused(true)}
                    onBlur={() => {
                        setFocused(false);
                        setOpen(false);
                        settle();
                    }}
                    placeholder={format === '12h' ? '9:00 AM' : '09:00'}
                    autoComplete="off"
                    role="combobox"
                    aria-label={ariaLabel}
                    aria-expanded={open}
                    aria-controls={listboxId}
                    aria-autocomplete="none"
                    aria-activedescendant={
                        open ? optionId(highlighted) : undefined
                    }
                    aria-invalid={invalid || unreadable}
                    aria-describedby={invalid ? errorId : undefined}
                    className="w-28 text-right tabular-nums"
                />
            </PopoverAnchor>

            <PopoverContent
                container={portalContainer}
                align="start"
                className={cn('p-1', anchorMinutes === null ? 'w-32' : 'w-44')}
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
                    {CLOCK_OPTIONS.map((clock) => {
                        const minutes = clockMinutes(clock) ?? 0;
                        const beforeAnchor =
                            anchorMinutes !== null && minutes <= anchorMinutes;
                        const hint = hintFor(clock);

                        return (
                            <li
                                key={clock}
                                id={optionId(clock)}
                                role="option"
                                aria-selected={clock === highlighted}
                                onMouseDown={(event) => event.preventDefault()}
                                onMouseMove={() => setHighlighted(clock)}
                                onClick={() => select(clock)}
                                className={cn(
                                    'flex cursor-default items-baseline justify-between gap-3 rounded-sm px-2 py-1.5 text-sm text-foreground tabular-nums',
                                    beforeAnchor &&
                                        'text-muted-foreground opacity-50',
                                    clock === highlighted &&
                                        'bg-accent text-accent-foreground',
                                    clock === value && 'font-semibold',
                                )}
                            >
                                <span>{formatClockValue(clock, format)}</span>
                                {hint !== null && (
                                    <span className="text-xs text-muted-foreground">
                                        {hint}
                                    </span>
                                )}
                            </li>
                        );
                    })}
                </ul>
            </PopoverContent>
        </Popover>
    );
}
