import {
    useCallback,
    useEffect,
    useRef,
    useState,
    useSyncExternalStore,
} from 'react';
import type { RefObject } from 'react';
import {
    EVENING_LABEL_KEY,
    LANDING_SECTIONS,
} from '@/components/landing/sections/sections';
import { CLOCK_FORMAT, workdayDate } from '@/components/landing/workday/time';
import {
    DAY_END_MINUTE,
    DAY_START_MINUTE,
    useActiveChapterId,
    useWorkdayFrame,
    useWorkdayMinute,
    useWorkdayPhase,
} from '@/components/landing/workday/workday-context';
import { useFormat } from '@/lib/format';
import type { WorkdayPhase } from '@/types/landing';

const PHASE_KEYS: Readonly<Record<WorkdayPhase, string>> = {
    morning: 'Morning',
    midday: 'Midday',
    afternoon: 'Afternoon',
    night: 'Evening',
};

const BEFORE_WORK_KEY = 'Before work';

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
        (beforeFirstSection ? BEFORE_WORK_KEY : EVENING_LABEL_KEY);

    return {
        clock: format.date(workdayDate(minute), CLOCK_FORMAT),
        phaseKey: PHASE_KEYS[phase],
        sectionKey,
    };
}

const dayShare = (minute: number) =>
    Math.min(
        1,
        Math.max(
            0,
            (minute - DAY_START_MINUTE) / (DAY_END_MINUTE - DAY_START_MINUTE),
        ),
    );

/**
 * Paints the day progress (07:30 → 21:30) as `scaleX` on the returned element, and the hour and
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
            barRef.current?.style.setProperty(
                'transform',
                `scaleX(${dayShare(minute).toFixed(4)})`,
            );
            hourHandRef.current?.style.setProperty(
                'transform',
                `rotate(${(minute * 0.5).toFixed(2)}deg)`,
            );
            minuteHandRef.current?.style.setProperty(
                'transform',
                `rotate(${(minute * 6).toFixed(2)}deg)`,
            );
        }, []),
    );

    return { barRef, hourHandRef, minuteHandRef };
}

/** True once the hero (`#top`) has left the viewport, with `bottomInset` as the observer's bottom margin. */
export function useHeroScrolledPast(bottomInset: string): boolean {
    const [isPast, setIsPast] = useState(false);

    useEffect(() => {
        const hero = document.getElementById('top');

        if (!hero) {
            return;
        }

        const observer = new IntersectionObserver(
            ([entry]) => setIsPast(!entry.isIntersecting),
            { rootMargin: `0px 0px ${bottomInset} 0px` },
        );

        observer.observe(hero);

        return () => observer.disconnect();
    }, [bottomInset]);

    return isPast;
}

const WIDE_QUERY = '(min-width: 1320px)';

function subscribeWide(onChange: () => void): () => void {
    const media = globalThis.matchMedia(WIDE_QUERY);

    media.addEventListener('change', onChange);

    return () => media.removeEventListener('change', onChange);
}

/** True from 1320px, where the dock replaces the compact time bar. False on the server. */
export function useIsDockWide(): boolean {
    return useSyncExternalStore(
        subscribeWide,
        () => globalThis.matchMedia(WIDE_QUERY).matches,
        () => false,
    );
}
