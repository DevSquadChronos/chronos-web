import type { ReactNode } from 'react';
import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useMemo,
    useRef,
    useSyncExternalStore,
} from 'react';
import type { WorkdayPhase } from '@/types/landing';

/** 07:30, the minute shown at the top of the page. */
export const DAY_START_MINUTE = 450;

/** 21:30, the minute shown once the closing section is reached. */
export const DAY_END_MINUTE = 1290;

/** Phase start minutes, used for the part-of-day label. */
const PHASE_STARTS: Readonly<Record<WorkdayPhase, number>> = {
    morning: DAY_START_MINUTE,
    midday: 690,
    afternoon: 900,
    night: 1200,
};

export function phaseOf(minute: number): WorkdayPhase {
    if (minute < PHASE_STARTS.midday) {
        return 'morning';
    }

    if (minute < PHASE_STARTS.afternoon) {
        return 'midday';
    }

    if (minute < PHASE_STARTS.night) {
        return 'afternoon';
    }

    return 'night';
}

type Anchor = { y: number; minute: number };

type ChapterEntry = { minute: number; element: HTMLElement; top: number };

type WorkdaySnapshot = {
    /** Fractional minute of the day for the current scroll position. */
    exact: number;
    /** Id of the last chapter whose landing point has been scrolled to, or null outside the chapters. */
    activeChapterId: string | null;
};

type WorkdayStore = {
    getSnapshot: () => WorkdaySnapshot;
    subscribe: (listener: () => void) => () => void;
    registerChapter: (
        id: string,
        minute: number,
        element: HTMLElement,
    ) => () => void;
};

const SERVER_SNAPSHOT: WorkdaySnapshot = {
    exact: DAY_START_MINUTE,
    activeChapterId: null,
};

const WorkdayContext = createContext<WorkdayStore | null>(null);

type WorkdayProviderProps = {
    readonly children: ReactNode;
    /** Id of the closing section; reaching it, or the bottom of the page, maps to 21:30. */
    readonly endId: string;
};

/** Scroll slack, in pixels, when deciding whether a section has been reached. */
const ACTIVE_TOLERANCE = 2;

/**
 * Makes the chapters' landing points, followed by the end's, strictly increasing and reachable.
 * Points from the first one the page cannot scroll to (or that would collide with the previous
 * one) are spread evenly between the last reachable point and `maxScroll`; the end lands on
 * `maxScroll` then. The page top (0) is the implicit point before the first.
 */
function spreadLandingPoints(
    points: readonly number[],
    maxScroll: number,
): number[] {
    const spread: number[] = [];
    let previous = 0;

    for (const point of points) {
        if (point <= previous || point >= maxScroll) {
            break;
        }

        spread.push(point);
        previous = point;
    }

    const rest = points.length - spread.length;

    for (let step = 1; step <= rest; step++) {
        spread.push(previous + ((maxScroll - previous) * step) / rest);
    }

    return spread;
}

/**
 * Maps the page scroll to a minute of the workday. The top of the page is 07:30; each chapter's
 * minute is reached at the scroll position a jump to its anchor lands on (its top, less its
 * `scroll-margin-top`), and the chapter becomes active there, so the clock, the active chapter
 * and the nav always agree. In between, the minute interpolates. Positions are measured
 * only on load, resize and registration, never while scrolling. Landing points the page cannot
 * scroll to (sections near the bottom) are spread over the scroll left above the bottom, so the
 * bottom of the page always reads 21:30.
 *
 * The context holds a stable store. Read it through the selector hooks below so each consumer
 * re-renders only when its own value changes.
 */
export function WorkdayProvider({ children, endId }: WorkdayProviderProps) {
    const chapters = useRef(new Map<string, ChapterEntry>());
    const anchors = useRef<Anchor[]>([]);
    const snapshot = useRef<WorkdaySnapshot>(SERVER_SNAPSHOT);
    const listeners = useRef(new Set<() => void>());
    const frame = useRef(0);

    const minuteAt = useCallback((y: number): number => {
        const list = anchors.current;

        if (list.length === 0) {
            return DAY_START_MINUTE;
        }

        /** The last anchor reached: on a tie within the tolerance, the later one wins. */
        const reached = list.findLastIndex(
            (anchor) => anchor.y <= y + ACTIVE_TOLERANCE,
        );

        if (reached === -1) {
            return list[0].minute;
        }

        const from = list[reached];
        const to = list[reached + 1];

        if (!to || y <= from.y + ACTIVE_TOLERANCE) {
            return from.minute;
        }

        return (
            from.minute +
            (to.minute - from.minute) *
                ((y - from.y) / Math.max(1, to.y - from.y))
        );
    }, []);

    const paint = useCallback(() => {
        const scrollY = globalThis.scrollY;
        const exact = minuteAt(scrollY);
        let activeChapterId: string | null = null;
        let activeMinute = -1;

        const end = anchors.current[anchors.current.length - 1];

        chapters.current.forEach(({ minute, top }, id) => {
            if (top <= scrollY + ACTIVE_TOLERANCE && minute > activeMinute) {
                activeChapterId = id;
                activeMinute = minute;
            }
        });

        if (end && scrollY >= end.y - ACTIVE_TOLERANCE) {
            activeChapterId = null;
        }

        snapshot.current = { exact, activeChapterId };
        listeners.current.forEach((listener) => listener());
    }, [minuteAt]);

    const measure = useCallback(() => {
        const maxScroll = Math.max(
            0,
            document.documentElement.scrollHeight - globalThis.innerHeight,
        );
        /** The scroll position an anchor jump to the element lands on: its top under the nav bar. */
        const landing = (element: HTMLElement) =>
            Math.min(
                maxScroll,
                Math.max(
                    0,
                    element.getBoundingClientRect().top +
                        globalThis.scrollY -
                        (parseFloat(
                            getComputedStyle(element).scrollMarginTop,
                        ) || 0),
                ),
            );
        const end = document.getElementById(endId);
        const entries = [...chapters.current.values()].sort(
            (a, b) => a.minute - b.minute,
        );
        const positions = spreadLandingPoints(
            [
                ...entries.map((entry) => landing(entry.element)),
                end ? landing(end) : maxScroll,
            ],
            maxScroll,
        );
        const next: Anchor[] = [{ y: 0, minute: DAY_START_MINUTE }];

        entries.forEach((entry, index) => {
            entry.top = positions[index];
            next.push({ y: entry.top, minute: entry.minute });
        });

        next.push({ y: positions[entries.length], minute: DAY_END_MINUTE });

        anchors.current = next;
    }, [endId]);

    const schedule = useCallback(
        (remeasure: boolean) => {
            if (frame.current) {
                if (!remeasure) {
                    return;
                }

                cancelAnimationFrame(frame.current);
            }

            frame.current = requestAnimationFrame(() => {
                frame.current = 0;

                if (remeasure) {
                    measure();
                }

                paint();
            });
        },
        [measure, paint],
    );

    useEffect(() => {
        const onScroll = () => schedule(false);
        const onResize = () => schedule(true);
        const resizeObserver = new ResizeObserver(onResize);
        let disposed = false;

        resizeObserver.observe(document.documentElement);
        schedule(true);
        void document.fonts?.ready.then(() => {
            if (!disposed) {
                onResize();
            }
        });
        globalThis.addEventListener('scroll', onScroll, { passive: true });
        globalThis.addEventListener('resize', onResize);

        return () => {
            disposed = true;
            cancelAnimationFrame(frame.current);
            frame.current = 0;
            resizeObserver.disconnect();
            globalThis.removeEventListener('scroll', onScroll);
            globalThis.removeEventListener('resize', onResize);
        };
    }, [schedule]);

    const store = useMemo<WorkdayStore>(
        () => ({
            getSnapshot: () => snapshot.current,
            subscribe: (listener) => {
                listeners.current.add(listener);

                return () => {
                    listeners.current.delete(listener);
                };
            },
            registerChapter: (id, minute, element) => {
                chapters.current.set(id, { minute, element, top: 0 });
                schedule(true);

                return () => {
                    chapters.current.delete(id);
                    schedule(true);
                };
            },
        }),
        [schedule],
    );

    return (
        <WorkdayContext.Provider value={store}>
            {children}
        </WorkdayContext.Provider>
    );
}

function useWorkdayStore(): WorkdayStore {
    const store = useContext(WorkdayContext);

    if (!store) {
        throw new Error('Workday hooks must be used inside a WorkdayProvider.');
    }

    return store;
}

function useWorkdaySelector<T>(select: (snapshot: WorkdaySnapshot) => T): T {
    const store = useWorkdayStore();

    return useSyncExternalStore(
        store.subscribe,
        () => select(store.getSnapshot()),
        () => select(SERVER_SNAPSHOT),
    );
}

/** Whole minute of the day (07:30 → 450). Re-renders once per displayed minute. */
export function useWorkdayMinute(): number {
    return useWorkdaySelector((snapshot) => Math.floor(snapshot.exact));
}

/** The current phase. Re-renders only when the phase changes. */
export function useWorkdayPhase(): WorkdayPhase {
    return useWorkdaySelector((snapshot) => phaseOf(snapshot.exact));
}

/** Id of the last chapter whose landing point has been scrolled to, or null. Re-renders only when it changes. */
export function useActiveChapterId(): string | null {
    return useWorkdaySelector((snapshot) => snapshot.activeChapterId);
}

/**
 * Calls `onFrame` with the fractional minute on every scroll frame, without re-rendering.
 * For per-frame painting (watch hands, progress bars). Also called once on subscribe.
 */
export function useWorkdayFrame(onFrame: (exactMinute: number) => void): void {
    const store = useWorkdayStore();
    const saved = useRef(onFrame);

    useEffect(() => {
        saved.current = onFrame;
    }, [onFrame]);

    useEffect(() => {
        const notify = () => saved.current(store.getSnapshot().exact);

        notify();

        return store.subscribe(notify);
    }, [store]);
}

/** Registers a chapter element with the scroll engine. Attach the returned callback as the chapter's `ref`. */
export function useRegisterChapter(
    id: string,
    minute: number,
): (element: HTMLElement | null) => void {
    const store = useWorkdayStore();
    const cleanup = useRef<(() => void) | null>(null);

    return useCallback(
        (element: HTMLElement | null) => {
            cleanup.current?.();
            cleanup.current = element
                ? store.registerChapter(id, minute, element)
                : null;
        },
        [id, minute, store],
    );
}
