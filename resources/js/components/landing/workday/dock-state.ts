import { useCallback, useEffect, useRef, useState } from 'react';
import type { RefObject } from 'react';
import { LANDING_SECTIONS } from '@/components/landing/sections/sections';
import {
    CLOCK_FORMAT,
    progressBetween,
    workdayDate,
} from '@/components/landing/workday/time';
import {
    DAY_END_MINUTE,
    DAY_START_MINUTE,
    useActiveChapterId,
    useWorkdayFrame,
    useWorkdayMinute,
    useWorkdayPhase,
} from '@/components/landing/workday/workday-context';
import { useMediaQuery } from '@/hooks/use-media-query';
import { useFormat } from '@/lib/format';
import type { WorkdayPhase } from '@/types/landing';

/**
 * Viewport width, in CSS pixels, from which the dock with the pocket watch replaces the compact
 * time bar. The `1320px` media queries in resources/css/landing.css and landing/dock.css match it.
 */
export const DOCK_MIN_WIDTH = 1320;

const DOCK_WIDE_QUERY = `(width >= ${DOCK_MIN_WIDTH}px)`;

const PHASE_KEYS: Readonly<Record<WorkdayPhase, string>> = {
    morning: 'Morning',
    midday: 'Midday',
    afternoon: 'Afternoon',
    night: 'Evening',
};

/** Section labels outside the sections: before the first one, and once the closing band is reached. */
const OFF_SECTION_KEYS = {
    beforeWork: 'Before work',
    dayDone: "Day's done",
} as const;

/** The readable side of the dock and the compact bar: clock text and the untranslated label keys. */
export function useWorkdayLabels(): {
    clock: string;
    phaseKey: string;
    sectionKey: string;
} {
    const format = useFormat();
    const minute = useWorkdayMinute();
    const phase = useWorkdayPhase();
    const activeChapterId = useActiveChapterId();
    const activeSection = LANDING_SECTIONS.find(
        (section) => section.id === activeChapterId,
    );

    const beforeFirstSection = minute < LANDING_SECTIONS[0].minute;
    const sectionKey =
        activeSection?.labelKey ??
        (beforeFirstSection
            ? OFF_SECTION_KEYS.beforeWork
            : OFF_SECTION_KEYS.dayDone);

    return {
        clock: format.date(workdayDate(minute), CLOCK_FORMAT),
        phaseKey: PHASE_KEYS[phase],
        sectionKey,
    };
}

/** Turns an hour and a minute hand to the given minute of the day. Either may be missing. */
export function paintClockHands(
    hourHand: HTMLElement | null,
    minuteHand: HTMLElement | null,
    minute: number,
): void {
    hourHand?.style.setProperty(
        'transform',
        `rotate(${(minute * 0.5).toFixed(2)}deg)`,
    );
    minuteHand?.style.setProperty(
        'transform',
        `rotate(${(minute * 6).toFixed(2)}deg)`,
    );
}

/**
 * Paints the day progress (07:30 → 21:30) as `scaleX` on the returned bar, and the hour and
 * minute hands of a small dial when their refs are attached. Per scroll frame, no re-render.
 */
export function useDayProgressPainter(): {
    barRef: RefObject<HTMLSpanElement | null>;
    hourHandRef: RefObject<HTMLElement | null>;
    minuteHandRef: RefObject<HTMLElement | null>;
} {
    const barRef = useRef<HTMLSpanElement>(null);
    const hourHandRef = useRef<HTMLElement>(null);
    const minuteHandRef = useRef<HTMLElement>(null);

    useWorkdayFrame(
        useCallback((minute: number) => {
            const share = progressBetween(
                minute,
                DAY_START_MINUTE,
                DAY_END_MINUTE,
            );

            barRef.current?.style.setProperty(
                'transform',
                `scaleX(${share.toFixed(4)})`,
            );
            paintClockHands(hourHandRef.current, minuteHandRef.current, minute);
        }, []),
    );

    return { barRef, hourHandRef, minuteHandRef };
}

/** True once the hero (`#top`) has left the viewport. */
export function useHeroScrolledPast(): boolean {
    const [isPast, setIsPast] = useState(false);

    useEffect(() => {
        const hero = document.getElementById('top');

        if (!hero) {
            return;
        }

        const observer = new IntersectionObserver(([entry]) =>
            setIsPast(!entry.isIntersecting),
        );

        observer.observe(hero);

        return () => observer.disconnect();
    }, []);

    return isPast;
}

/** True from `DOCK_MIN_WIDTH`, where the dock replaces the compact time bar. False on the server. */
export function useIsDockWide(): boolean {
    return useMediaQuery(DOCK_WIDE_QUERY);
}
