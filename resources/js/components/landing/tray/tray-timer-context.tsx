import type { ReactNode } from 'react';
import {
    createContext,
    useCallback,
    useContext,
    useMemo,
    useState,
} from 'react';
import { useTicker } from '@/hooks/use-ticker';

export type TimeboxMode = 'notify' | 'pause';

/** A task in the demo tray. Keys, names and projects are sample data and are shown as written. */
export type TrayTask = {
    readonly id: string;
    readonly key: string | null;
    readonly name: string;
    readonly project: string;
    /** Seconds tracked today; ticks while the task runs. */
    readonly todaySeconds: number;
    /** Last time it was timed, for tasks not timed today. */
    readonly recent: {
        readonly seconds: number;
        readonly daysAgo: number;
    } | null;
    readonly timeboxSeconds: number | null;
    readonly timeboxMode: TimeboxMode | null;
};

const INITIAL_TASKS: readonly TrayTask[] = [
    {
        id: 'dtt-142',
        key: 'Chronos-142',
        name: 'Checkout retries',
        project: 'Storefront',
        todaySeconds: 4328,
        recent: null,
        timeboxSeconds: 7200,
        timeboxMode: 'notify',
    },
    {
        id: 'dtt-145',
        key: 'Chronos-145',
        name: 'Refund webhook',
        project: 'Storefront',
        todaySeconds: 1260,
        recent: null,
        timeboxSeconds: 5400,
        timeboxMode: 'pause',
    },
    {
        id: 'sprint-sync',
        key: null,
        name: 'Sprint sync',
        project: 'Internal',
        todaySeconds: 900,
        recent: null,
        timeboxSeconds: null,
        timeboxMode: null,
    },
    {
        id: 'ops-31',
        key: 'OPS-31',
        name: 'Deploy checklist',
        project: 'Platform',
        todaySeconds: 0,
        recent: { seconds: 7800, daysAgo: 1 },
        timeboxSeconds: 3600,
        timeboxMode: 'notify',
    },
    {
        id: 'dtt-118',
        key: 'Chronos-118',
        name: 'Order export CSV',
        project: 'Storefront',
        todaySeconds: 0,
        recent: { seconds: 2700, daysAgo: 4 },
        timeboxSeconds: null,
        timeboxMode: null,
    },
    {
        id: 'des-9',
        key: 'DES-9',
        name: 'Onboarding screens',
        project: 'Design',
        todaySeconds: 0,
        recent: { seconds: 5400, daysAgo: 5 },
        timeboxSeconds: null,
        timeboxMode: null,
    },
];

type TrayTimerValue = {
    tasks: readonly TrayTask[];
    current: TrayTask;
    running: boolean;
    /** Starts a task from the tray. */
    start: (task: TrayTask) => void;
    toggle: () => void;
};

const TrayTimerContext = createContext<TrayTimerValue | null>(null);

/**
 * One demo timer shared by the hero tray and the fake menu bar, so starting a
 * task anywhere shows up everywhere. Ticks once a second while running and the tab is visible;
 * a task with a "pause" timebox pauses at its limit.
 */
export function TrayTimerProvider({
    children,
}: {
    readonly children: ReactNode;
}) {
    const [tasks, setTasks] = useState<readonly TrayTask[]>(INITIAL_TASKS);
    const [currentId, setCurrentId] = useState(INITIAL_TASKS[0].id);
    const [running, setRunning] = useState(true);

    useTicker(
        () => {
            let reachedLimit = false;

            setTasks((list) =>
                list.map((task) => {
                    if (task.id !== currentId) {
                        return task;
                    }

                    const todaySeconds = task.todaySeconds + 1;

                    if (
                        task.timeboxMode === 'pause' &&
                        task.timeboxSeconds !== null &&
                        todaySeconds >= task.timeboxSeconds
                    ) {
                        reachedLimit = true;
                    }

                    return { ...task, todaySeconds };
                }),
            );

            if (reachedLimit) {
                setRunning(false);
            }
        },
        1000,
        running,
    );

    const start = useCallback((task: TrayTask) => {
        setTasks((list) =>
            list.map((item) =>
                item.id === task.id && item.todaySeconds === 0
                    ? { ...item, todaySeconds: 1 }
                    : item,
            ),
        );
        setCurrentId(task.id);
        setRunning(true);
    }, []);

    const toggle = useCallback(() => setRunning((value) => !value), []);

    const current = tasks.find((task) => task.id === currentId) ?? tasks[0];

    const value = useMemo<TrayTimerValue>(
        () => ({ tasks, current, running, start, toggle }),
        [tasks, current, running, start, toggle],
    );

    return (
        <TrayTimerContext.Provider value={value}>
            {children}
        </TrayTimerContext.Provider>
    );
}

export function useTrayTimer(): TrayTimerValue {
    const context = useContext(TrayTimerContext);

    if (!context) {
        throw new Error(
            'useTrayTimer must be used inside a TrayTimerProvider.',
        );
    }

    return context;
}

/** "01:12:08": hours, minutes and seconds, as the menu bar and tray show elapsed time. */
export function formatElapsed(seconds: number): string {
    const pad = (value: number) => String(value).padStart(2, '0');

    return `${pad(Math.floor(seconds / 3600))}:${pad(Math.floor(seconds / 60) % 60)}:${pad(seconds % 60)}`;
}

/** "47:52" or "1:08:59": time left on a timebox. */
export function formatCountdown(seconds: number): string {
    const pad = (value: number) => String(value).padStart(2, '0');
    const safe = Math.max(0, seconds);

    return safe >= 3600
        ? `${Math.floor(safe / 3600)}:${pad(Math.floor(safe / 60) % 60)}:${pad(safe % 60)}`
        : `${pad(Math.floor(safe / 60))}:${pad(safe % 60)}`;
}
