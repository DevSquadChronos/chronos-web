import { useRef, useState } from 'react';
import type { CSSProperties, PointerEvent, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { CHECKOUT_TASK, REFUND_TASK } from '@/components/landing/demo-data';
import type {
    IdleAnswer,
    LaneBlock,
    ScreencastInterval,
} from '@/components/landing/sections/hour-ledger-data';
import {
    APPS_LANE,
    CALENDAR_LANE,
    HOUR_START_MINUTE,
    INITIAL_MINUTE,
    LEDGER_MINUTES,
    SCREENCAST_INTERVALS,
    screencastMinutes,
    shownKind,
    timerLane,
} from '@/components/landing/sections/hour-ledger-data';
import HourReadout from '@/components/landing/sections/hour-readout';
import LandingSection from '@/components/landing/sections/landing-section';
import SectionHeader from '@/components/landing/sections/section-header';
import { useHourClock } from '@/components/landing/sections/use-hour-clock';
import { workdayDate } from '@/components/landing/workday/time';
import { useInViewOnce } from '@/hooks/use-in-view-once';
import { useIsClient } from '@/hooks/use-is-client';
import { useReducedMotion } from '@/hooks/use-reduced-motion';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';

const AXIS_TICKS = [0, 15, 30, 45, 60] as const;

const TRACK = 'grid h-[30px] grid-cols-[repeat(60,minmax(0,1fr))] gap-x-px';

/** The legend under the bars: task keys are sample data, the rest is translated. */
const LEGEND: ReadonlyArray<{
    readonly id: string;
    readonly swatch: string;
    readonly label: string | null;
    readonly labelKey: string | null;
}> = [
    {
        id: 'a',
        swatch: 'bg-(--lp-fill-a)',
        label: CHECKOUT_TASK.key,
        labelKey: null,
    },
    {
        id: 'meet',
        swatch: 'bg-(--lp-fill-meet)',
        label: null,
        labelKey: 'Meeting',
    },
    {
        id: 'b',
        swatch: 'bg-(--lp-fill-b)',
        label: REFUND_TASK.key,
        labelKey: null,
    },
    {
        id: 'idle',
        swatch: 'lp-hour-idle-swatch',
        label: null,
        labelKey: 'Idle',
    },
];

function LaneBlocks({ blocks }: { readonly blocks: ReadonlyArray<LaneBlock> }) {
    const { t } = useTranslation();

    return blocks.map((block) => (
        <div
            key={`${block.from}-${block.tone}`}
            className="lp-hour-block max-sm:px-[5px] max-sm:text-[11.5px]"
            data-tone={block.tone}
            style={{ gridColumn: `${block.from + 1} / ${block.to + 2}` }}
        >
            <span>
                {block.labelKey === null ? block.label : t(block.labelKey)}
            </span>
        </div>
    ));
}

function Lane({
    label,
    children,
}: {
    readonly label: string;
    readonly children: ReactNode;
}) {
    return (
        <div className="grid items-center gap-1 sm:grid-cols-[96px_minmax(0,1fr)] sm:gap-3">
            <span className="text-[13px] font-bold text-(--lp-ink-2)">
                {label}
            </span>
            <div className={TRACK}>{children}</div>
        </div>
    );
}

/** "One hour, minute by minute.": an hour of tracked work you can scrub through, minute by minute. */
export default function HourSection() {
    const { t } = useTranslation();
    const format = useFormat();
    const isClient = useIsClient();
    const reducedMotion = useReducedMotion();
    const [ledgerRef, seen] = useInViewOnce<HTMLDivElement>(0.3);
    const barsRef = useRef<HTMLDivElement>(null);

    const [minute, setMinute] = useState(INITIAL_MINUTE);
    const [interval, setScreencastInterval] = useState<ScreencastInterval>(10);
    const [blurred, setBlurred] = useState(false);
    const [answer, setAnswer] = useState<IdleAnswer>(null);

    const clock = useHourClock();

    const selectFromPointer = (event: PointerEvent<HTMLDivElement>) => {
        const bounds = barsRef.current?.getBoundingClientRect();

        if (!bounds || bounds.width === 0) {
            return;
        }

        const x = Math.min(
            bounds.width - 1,
            Math.max(0, event.clientX - bounds.left),
        );

        setMinute(Math.floor((x / bounds.width) * 60));
    };

    const isRising = isClient && !reducedMotion && seen;
    const isCollapsed = isClient && !reducedMotion && !seen;

    return (
        <LandingSection id="hour" headingId="hour-h">
            <div className="lp-wrap">
                <SectionHeader
                    id="hour"
                    headingId="hour-h"
                    title={t('One hour, minute by minute.')}
                    lede={t(
                        'Here is what Chronos keeps for one hour of work: the task on the timer, how active the keyboard and mouse were, the meeting it noticed, the screencasts it took, and the moment it asked if you were still there.',
                    )}
                />

                <div className="grid items-start gap-[clamp(20px,3vw,36px)] min-[1101px]:grid-cols-[minmax(0,8fr)_minmax(0,4fr)]">
                    <div
                        ref={ledgerRef}
                        className={cn(
                            'lp-hour-ledger min-w-0 rounded-(--lp-r-lg) border border-(--lp-line) bg-(--lp-surface) p-[clamp(16px,2.4vw,28px)]',
                            isCollapsed && 'is-pre',
                            isRising && 'is-rising',
                        )}
                    >
                        <div className="mb-[22px] flex flex-wrap items-center justify-between gap-x-5 gap-y-3">
                            <div className="flex flex-wrap items-center gap-3">
                                <strong className="text-lg tracking-[-0.02em] first-letter:uppercase">
                                    {format.date(
                                        workdayDate(HOUR_START_MINUTE),
                                        { weekday: 'long' },
                                    )}
                                </strong>
                                <span className="font-mono text-[15px] text-(--lp-ink-2) tabular-nums">
                                    {`${clock(0)} – ${clock(60)}`}
                                </span>
                                <span className="lp-try">
                                    <svg
                                        viewBox="0 0 24 24"
                                        className="size-[13px]"
                                        aria-hidden="true"
                                    >
                                        <path
                                            d="M6 3.5 18.5 12l-5.6 1.2 3.2 6.1-2.6 1.3-3.1-6.1L6 18.4Z"
                                            fill="currentColor"
                                        />
                                    </svg>
                                    {t('Interactive')}
                                </span>
                            </div>
                            <div className="inline-flex flex-wrap items-center gap-2.5 text-sm text-(--lp-ink-2)">
                                <span id="hour-interval-label">
                                    {t('Screencast every')}
                                </span>
                                <div
                                    className="inline-flex rounded-full bg-(--lp-surface-2) p-[3px]"
                                    role="group"
                                    aria-labelledby="hour-interval-label"
                                >
                                    {SCREENCAST_INTERVALS.map((option) => (
                                        <button
                                            key={option}
                                            type="button"
                                            aria-pressed={option === interval}
                                            className="lp-live-ctl rounded-full px-3 py-[5px] text-[13px] font-bold text-(--lp-ink-2) hover:text-(--lp-ink) aria-pressed:bg-(--lp-surface) aria-pressed:text-(--lp-ink) aria-pressed:shadow-[0_0_0_1px_var(--lp-line-strong)]"
                                            onClick={() =>
                                                setScreencastInterval(option)
                                            }
                                        >
                                            {format.number(option, {
                                                style: 'unit',
                                                unit: 'minute',
                                                unitDisplay: 'short',
                                            })}
                                        </button>
                                    ))}
                                </div>
                            </div>
                        </div>

                        <div className="flex flex-col gap-2" aria-hidden="true">
                            <Lane label={t('Timer')}>
                                <LaneBlocks blocks={timerLane(answer)} />
                            </Lane>
                            <Lane label={t('Calendar')}>
                                <LaneBlocks blocks={CALENDAR_LANE} />
                            </Lane>
                            <Lane label={t('Apps')}>
                                <LaneBlocks blocks={APPS_LANE} />
                            </Lane>
                            <Lane label={t('Screencasts')}>
                                {screencastMinutes(interval).map(
                                    (shotMinute) => (
                                        <div
                                            key={shotMinute}
                                            className="row-start-1 size-2.5 place-self-center rounded-[3px] bg-(--lp-brand-ink)"
                                            style={{
                                                gridColumn: `${shotMinute + 1}`,
                                            }}
                                        />
                                    ),
                                )}
                            </Lane>
                        </div>

                        <div
                            className="relative cursor-ew-resize touch-pan-y sm:ml-[108px]"
                            aria-hidden="true"
                            onPointerDown={selectFromPointer}
                            onPointerMove={(event) => {
                                if (
                                    event.pointerType === 'mouse' ||
                                    event.buttons
                                ) {
                                    selectFromPointer(event);
                                }
                            }}
                        >
                            <div
                                ref={barsRef}
                                className="mt-3 grid h-[120px] grid-cols-[repeat(60,minmax(0,1fr))] items-end gap-x-px sm:h-[150px]"
                            >
                                {LEDGER_MINUTES.map((entry) => {
                                    const kind = shownKind(entry, answer);
                                    const height =
                                        kind === 'idle' || kind === 'gone'
                                            ? 3
                                            : Math.max(4, entry.activity);

                                    return (
                                        <div
                                            key={entry.minute}
                                            className="lp-hour-bar"
                                            data-kind={kind}
                                            style={
                                                {
                                                    '--h': `${height}%`,
                                                    '--i': entry.minute,
                                                } as CSSProperties
                                            }
                                        />
                                    );
                                })}
                            </div>
                            <div
                                className="lp-hour-cursor"
                                style={{
                                    left: `${(((minute + 0.5) / 60) * 100).toFixed(3)}%`,
                                }}
                            />
                            <div className="relative h-[26px] border-t border-(--lp-line-strong) font-mono text-[12.5px] text-(--lp-ink-3) tabular-nums">
                                {AXIS_TICKS.map((tick) => (
                                    <span
                                        key={tick}
                                        className={cn(
                                            'absolute top-0 pt-2 leading-none whitespace-nowrap',
                                            tick === 0 && 'left-0',
                                            tick === 60 && 'right-0',
                                            tick > 0 &&
                                                tick < 60 &&
                                                '-translate-x-1/2',
                                        )}
                                        style={
                                            tick > 0 && tick < 60
                                                ? {
                                                      left: `${((tick / 60) * 100).toFixed(3)}%`,
                                                  }
                                                : undefined
                                        }
                                    >
                                        {clock(tick)}
                                    </span>
                                ))}
                            </div>
                        </div>

                        <div className="mt-3.5">
                            <label
                                htmlFor="hour-scrub"
                                className="mb-1.5 block text-[13px] font-bold text-(--lp-ink-2)"
                            >
                                {t(
                                    'Drag across the hour, or use the arrow keys',
                                )}
                            </label>
                            <input
                                id="hour-scrub"
                                type="range"
                                min={0}
                                max={59}
                                step={1}
                                value={minute}
                                aria-valuetext={clock(minute)}
                                className="lp-live-ctl h-7 w-full cursor-pointer accent-(--lp-brand)"
                                onChange={(event) =>
                                    setMinute(Number(event.target.value))
                                }
                            />
                        </div>

                        <div
                            className="mt-3 flex flex-wrap gap-x-[18px] gap-y-2 text-[13px] text-(--lp-ink-2)"
                            aria-label={t('Legend')}
                            role="group"
                        >
                            {LEGEND.map((item) => (
                                <span
                                    key={item.id}
                                    className="inline-flex items-center gap-[7px]"
                                >
                                    <i
                                        className={cn(
                                            'inline-block size-3 rounded-[3px]',
                                            item.swatch,
                                        )}
                                    />
                                    {item.labelKey === null
                                        ? item.label
                                        : t(item.labelKey)}
                                </span>
                            ))}
                            <span>{t('Bar height is activity level')}</span>
                        </div>
                    </div>

                    <HourReadout
                        minute={minute}
                        interval={interval}
                        answer={answer}
                        blurred={blurred}
                        onAnswer={setAnswer}
                        onToggleBlur={() => setBlurred((value) => !value)}
                    />
                </div>
            </div>
        </LandingSection>
    );
}
