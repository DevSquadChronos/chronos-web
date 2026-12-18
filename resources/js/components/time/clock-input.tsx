import { ChevronUpIcon, ClockIcon } from 'lucide-react';
import { useCallback, useEffect, useId, useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Input } from '@/components/ui/input';
import {
    Popover,
    PopoverAnchor,
    PopoverContent,
} from '@/components/ui/popover';
import { usePortalContainer } from '@/hooks/use-portal-container';
import { useFormat } from '@/lib/format';
import {
    clockMinutes,
    formatClock,
    formatClockValue,
    parseClock,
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
    limitToNowIn?: string;
    earliest?: string;
    latest?: string;
}>;

function optionsBetween(
    earliest: string | null,
    latest: string | null,
    pinned: string | null,
): readonly string[] {
    const clocks = [
        ...new Set([
            ...CLOCK_OPTIONS,
            ...[pinned, earliest, latest].filter(
                (clock): clock is string => clock !== null,
            ),
        ]),
    ].sort((left, right) => left.localeCompare(right));

    return clocks.filter(
        (clock) =>
            (earliest === null || clock >= earliest) &&
            (latest === null || clock <= latest),
    );
}

function earlierOf(left: string | null, right: string | null): string | null {
    if (left === null || right === null) {
        return left ?? right;
    }

    return left < right ? left : right;
}

function clamp(
    clock: string,
    earliest: string | null,
    latest: string | null,
): string {
    if (earliest !== null && clock < earliest) {
        return earliest;
    }

    return latest !== null && clock > latest ? latest : clock;
}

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
    limitToNowIn,
    earliest,
    latest: latestAllowed,
}: Props) {
    const { t } = useTranslation();
    const { duration } = useFormat();
    const [open, setOpen] = useState(false);
    const [highlighted, setHighlighted] = useState(DEFAULT_CLOCK);
    const [text, setText] = useState(() => displayOf(value, format));
    const [focused, setFocused] = useState(false);
    const [previousValue, setPreviousValue] = useState(value);
    const [latest, setLatest] = useState<string | null>(null);
    const [typedFuture, setTypedFuture] = useState(false);
    const inputRef = useRef<HTMLInputElement>(null);
    const listRef = useRef<HTMLUListElement | null>(null);
    const listboxId = useId();
    const portalContainer = usePortalContainer();

    if (value !== previousValue) {
        setPreviousValue(value);

        if (!focused || (parseClock(text) ?? '') !== value) {
            setText(displayOf(value, format));
            setTypedFuture(false);
        }
    }

    const unreadable = text.trim() !== '' && parseClock(text) === null;
    const anchorMinutes = anchor === undefined ? null : clockMinutes(anchor);

    const pinned = clockMinutes(value) === null ? (suggested ?? null) : value;
    const lowest = earliest ?? null;
    const options = optionsBetween(lowest, latest, pinned);

    const optionId = (clock: string) => `${listboxId}-${clock}`;

    const currentClock = (): string | null =>
        limitToNowIn === undefined
            ? null
            : formatClock(new Date().toISOString(), limitToNowIn);

    const isFuture = (clock: string): boolean => {
        const now = currentClock();

        return now !== null && clock > now;
    };

    const openList = () => {
        const highest = earlierOf(currentClock(), latestAllowed ?? null);

        setLatest(highest);
        setHighlighted(clamp(pinned ?? DEFAULT_CLOCK, lowest, highest));
        setOpen(true);
    };

    const select = (clock: string) => {
        setTypedFuture(isFuture(clock));
        setText(displayOf(clock, format));
        onChange(clock);
        setOpen(false);
    };

    const type = (next: string) => {
        const parsed = parseClock(next);

        setText(next);
        setTypedFuture(parsed !== null && isFuture(parsed));
        onChange(parsed ?? '');

        if (parsed !== null) {
            setHighlighted(parsed);
        }
    };

    const settle = () => {
        const parsed = parseClock(text);

        if (parsed !== null) {
            setText(displayOf(parsed, format));
        }
    };

    const moveHighlight = (offset: number) => {
        const index = options.indexOf(highlighted);
        const next = Math.min(options.length - 1, Math.max(0, index + offset));

        setHighlighted(options[next]);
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

        if (minutes <= anchorMinutes) {
            return null;
        }

        const elapsed = minutes - anchorMinutes;

        return duration(
            elapsed * 60,
            elapsed % 60 === 0 ? 'compact' : 'dashboard',
        );
    };

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverAnchor asChild>
                <div className="relative w-full">
                    <Input
                        ref={inputRef}
                        autoFocus={autoFocus}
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
                        placeholder={format === '12h' ? '--:-- --' : '--:--'}
                        autoComplete="off"
                        role="combobox"
                        aria-label={ariaLabel}
                        aria-expanded={open}
                        aria-controls={listboxId}
                        aria-autocomplete="none"
                        aria-activedescendant={
                            open ? optionId(highlighted) : undefined
                        }
                        aria-invalid={invalid || unreadable || typedFuture}
                        aria-describedby={invalid ? errorId : undefined}
                        className="h-10 w-full pr-8 pl-3 font-mono text-[13px] tabular-nums"
                    />
                    <span
                        aria-hidden="true"
                        className={cn(
                            'pointer-events-none absolute inset-y-0 right-2.5 flex items-center',
                            open ? 'text-brand' : 'text-muted-foreground',
                        )}
                    >
                        {open ? (
                            <ChevronUpIcon className="size-4" />
                        ) : (
                            <ClockIcon className="size-4" />
                        )}
                    </span>
                </div>
            </PopoverAnchor>

            <PopoverContent
                container={portalContainer}
                align="start"
                className="w-(--radix-popover-trigger-width) min-w-[220px] overflow-hidden p-0"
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
                    className="flex max-h-[302px] flex-col gap-0.5 overflow-y-auto p-1.5"
                >
                    {options.map((clock) => {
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
                                onKeyDown={(event) => {
                                    if (event.key === 'Enter') {
                                        select(clock);
                                    }
                                }}
                                className={cn(
                                    'flex min-h-9 shrink-0 cursor-pointer items-center justify-between gap-2 rounded-lg px-2 text-sm text-foreground tabular-nums',
                                    beforeAnchor && 'text-muted-foreground',
                                    clock === value &&
                                        'bg-accent font-bold text-brand',
                                    clock === highlighted && 'bg-muted',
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
                <div
                    aria-hidden="true"
                    className="flex justify-between gap-2 border-t border-divider px-3 py-2 text-xs text-muted-foreground"
                >
                    <span>{t('↑ ↓ move · Enter pick')}</span>
                    <span>{t('Esc close')}</span>
                </div>
            </PopoverContent>
        </Popover>
    );
}
