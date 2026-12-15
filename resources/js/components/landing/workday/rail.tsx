import { useCallback, useRef } from 'react';
import { useTranslation } from 'react-i18next';
import PocketWatch from '@/components/landing/workday/pocket-watch';
import {
    CLOCK_FORMAT,
    trackedMinutesAt,
    workdayDate,
} from '@/components/landing/workday/time';
import {
    DAY_END_MINUTE,
    DAY_START_MINUTE,
    useWorkdayFrame,
    useWorkdayMinute,
    useWorkdayPhase,
} from '@/components/landing/workday/workday-context';
import { useIsClient } from '@/hooks/use-is-client';
import { useFormat } from '@/lib/format';
import type { WorkdayPhase } from '@/types/landing';

const PHASE_LABELS: Readonly<Record<WorkdayPhase, { labelKey: string }>> = {
    morning: { labelKey: 'Morning' },
    midday: { labelKey: 'Midday' },
    afternoon: { labelKey: 'Afternoon' },
    night: { labelKey: 'Evening' },
};

/** Clock, phase with today's weekday, and time tracked so far, for the current scroll minute. */
function useRailReadout() {
    const { t } = useTranslation();
    const format = useFormat();
    const isClient = useIsClient();
    const minute = useWorkdayMinute();
    const phase = useWorkdayPhase();

    return {
        clock: format.date(workdayDate(minute), CLOCK_FORMAT),
        phase: t(PHASE_LABELS[phase].labelKey),
        weekday: isClient ? format.date(new Date(), { weekday: 'long' }) : null,
        tracked: t('{{duration}} tracked so far', {
            duration: format.duration(trackedMinutesAt(minute) * 60, 'full'),
        }),
    };
}

/**
 * The workday clock beside the chapters. From 1024px it is a sticky column with the pocket watch
 * and a readout; below that it is a compact sticky strip under the nav with a day progress bar.
 * Renders two grid items on purpose so each can stick against the whole workday grid.
 */
export default function WorkdayRail() {
    const { t } = useTranslation();
    const { clock, phase, weekday, tracked } = useRailReadout();
    const progressRef = useRef<HTMLSpanElement>(null);

    useWorkdayFrame(
        useCallback((minute: number) => {
            const share =
                (minute - DAY_START_MINUTE) /
                (DAY_END_MINUTE - DAY_START_MINUTE);

            progressRef.current?.style.setProperty(
                'transform',
                `scaleX(${Math.min(1, Math.max(0, share))})`,
            );
        }, []),
    );

    const phaseLine = (
        <>
            {phase}
            <span aria-hidden> · </span>
            <span className="inline-block min-w-[5.5em]">{weekday}</span>
        </>
    );

    return (
        <>
            <aside
                aria-label={t('Workday clock')}
                className="sticky top-24 hidden flex-col items-center gap-6 self-start lg:flex"
            >
                <PocketWatch />
                <div
                    aria-live="off"
                    className="w-full rounded-2xl bg-[rgba(11,15,34,.62)] px-5 py-4 text-center text-white shadow-[0_32px_64px_-24px_rgba(0,0,0,.6),0_0_0_1px_rgba(212,196,234,.14)] backdrop-blur-md"
                >
                    <p className="bg-[linear-gradient(160deg,#FFFFFF_0%,#E4E4E9_18%,#B3B3BC_42%,#F6F6F8_56%,#C9C9D1_74%,#EDEDF0_100%)] bg-clip-text font-mono text-[52px] leading-none font-semibold tracking-[-.04em] text-transparent tabular-nums">
                        {clock}
                    </p>
                    <p className="mt-2 text-sm text-[#D4C4EA]">{phaseLine}</p>
                    <p className="mt-1 text-sm text-[#C9CBD8] tabular-nums">
                        {tracked}
                    </p>
                </div>
            </aside>
            <aside
                aria-label={t('Workday clock')}
                className="sticky top-16 z-20 -mx-4 self-start border-b border-[rgba(212,196,234,.14)] bg-[rgba(11,15,34,.72)] px-4 pt-3 text-white backdrop-blur-lg sm:-mx-8 sm:px-8 lg:hidden"
            >
                <div
                    aria-live="off"
                    className="flex items-baseline gap-3 text-sm"
                >
                    <span className="font-mono text-2xl leading-none font-semibold tracking-[-.03em] tabular-nums">
                        {clock}
                    </span>
                    <span className="min-w-0 truncate text-[#D4C4EA]">
                        {phaseLine}
                    </span>
                    <span className="ml-auto hidden text-[#C9CBD8] tabular-nums sm:inline">
                        {tracked}
                    </span>
                </div>
                <div
                    aria-hidden
                    className="-mx-4 mt-3 h-0.5 bg-white/10 sm:-mx-8"
                >
                    <span
                        ref={progressRef}
                        className="block h-full origin-left bg-electric shadow-[0_0_8px_rgba(83,244,255,.7)]"
                        style={{ transform: 'scaleX(0)' }}
                    />
                </div>
            </aside>
        </>
    );
}
