import { BatteryFull, Pause, Play, Search, Wifi } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import ChapterFrame from '@/components/landing/chapters/chapter-frame';
import { useElapsedLabel } from '@/components/landing/chapters/chapter-timer-elapsed';
import { projectOf, TASKS } from '@/components/landing/mocks/data';
import type { MockTask } from '@/components/landing/mocks/data';
import { CLOCK_FORMAT, workdayDate } from '@/components/landing/workday/time';
import { useInViewOnce } from '@/hooks/use-in-view-once';
import { useReducedMotion } from '@/hooks/use-reduced-motion';
import { useTicker } from '@/hooks/use-ticker';
import chronosMark from '@/images/chronos-mark.png';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';

const CHAPTER_MINUTE = 522;
const QUERY = 'retro';
const TYPE_DELAY_MS = 600;
const TYPE_STEP_MS = 140;
const START_DELAY_MS = 800;
const MENU_BAR_TITLE_LENGTH = 20;
const TIMEBOX_SECONDS = 45 * 60;
const PAUSED_SYMBOL = '⏸︎';
const RETURN_KEY = '↵';
const SLASH_KEY = '/';
const COMMAND_KEY = '⌘K';

/** The first task matching the typed query, started when the typing ends. */
const AUTO_TASK = TASKS.find((task) => matchesQuery(task, QUERY)) ?? TASKS[0];

function matchesQuery(task: MockTask, query: string): boolean {
    const needle = query.trim().toLowerCase();

    return [task.title, projectOf(task).name].some((value) =>
        value.toLowerCase().includes(needle),
    );
}

function truncateTitle(title: string): string {
    return title.length > MENU_BAR_TITLE_LENGTH
        ? `${title.slice(0, MENU_BAR_TITLE_LENGTH - 1)}…`
        : title;
}

function Key({ children }: { readonly children: ReactNode }) {
    return (
        <kbd className="inline-flex h-5 min-w-5 items-center justify-center rounded-[5px] border border-border bg-muted px-1 font-mono text-[11px] font-semibold text-foreground">
            {children}
        </kbd>
    );
}

type TaskRowProps = {
    readonly task: MockTask;
    readonly highlighted: boolean;
    readonly running: boolean;
    readonly onStart: (taskId: string) => void;
};

function TaskRow({ task, highlighted, running, onStart }: TaskRowProps) {
    const project = projectOf(task);

    return (
        <li>
            <button
                type="button"
                onClick={() => onStart(task.id)}
                aria-current={running ? 'true' : undefined}
                className={cn(
                    'group flex w-full flex-col items-start rounded-[6px] px-2.5 py-1.5 text-left text-[13px] outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring',
                    highlighted &&
                        'bg-primary text-primary-foreground hover:bg-primary',
                )}
            >
                <span className="w-full truncate font-medium">
                    {task.title}
                </span>
                <span
                    className={cn(
                        'flex w-full items-center gap-1.5 truncate text-[11px] text-muted-foreground',
                        highlighted && 'text-primary-foreground/80',
                    )}
                >
                    <span
                        aria-hidden
                        className="size-1.5 shrink-0 rounded-full"
                        style={{ backgroundColor: project.color }}
                    />
                    {project.name}
                </span>
            </button>
        </li>
    );
}

/** 08:42 — the timer in the macOS menu bar: search a task, press Enter, the time runs in the menu bar. */
export default function ChapterTimer() {
    const { t } = useTranslation();
    const format = useFormat();
    const elapsedLabel = useElapsedLabel();
    const reducedMotion = useReducedMotion();
    const [ref, seen] = useInViewOnce<HTMLDivElement>();
    const [typedCount, setTypedCount] = useState(0);
    const [pickedTaskId, setPickedTaskId] = useState<string | null>(null);
    const [sessionSeconds, setSessionSeconds] = useState(0);
    const [paused, setPaused] = useState(false);

    useEffect(() => {
        if (!seen || reducedMotion) {
            return;
        }

        const timers = Array.from({ length: QUERY.length }, (_, index) =>
            setTimeout(
                () => setTypedCount(index + 1),
                TYPE_DELAY_MS + (index + 1) * TYPE_STEP_MS,
            ),
        );

        timers.push(
            setTimeout(
                () => setPickedTaskId((current) => current ?? AUTO_TASK.id),
                TYPE_DELAY_MS + QUERY.length * TYPE_STEP_MS + START_DELAY_MS,
            ),
        );

        return () => timers.forEach(clearTimeout);
    }, [seen, reducedMotion]);

    const query = reducedMotion ? QUERY : QUERY.slice(0, typedCount);
    const typing = !reducedMotion && typedCount < QUERY.length;
    const runningTaskId = pickedTaskId ?? (reducedMotion ? AUTO_TASK.id : null);
    const runningTask = TASKS.find((task) => task.id === runningTaskId);

    useTicker(
        () => setSessionSeconds((seconds) => seconds + 1),
        1000,
        runningTask !== undefined && !paused,
    );

    const startTask = (taskId: string) => {
        if (taskId !== runningTaskId) {
            setSessionSeconds(0);
        }

        setPickedTaskId(taskId);
        setPaused(false);
    };

    const matches = TASKS.filter((task) => matchesQuery(task, query));
    const highlightedId =
        runningTaskId ?? (query === '' ? null : matches[0]?.id);
    const todayTasks = TASKS.filter((task) => task.trackedToday > 0);
    const recentTasks = TASKS.filter((task) => task.trackedToday === 0);
    const elapsed = runningTask
        ? elapsedLabel(runningTask.trackedToday + sessionSeconds)
        : '';
    const timeboxLeft = elapsedLabel(TIMEBOX_SECONDS - sessionSeconds);

    const renderRows = (tasks: readonly MockTask[]) => (
        <ul className="flex flex-col gap-0.5">
            {tasks.map((task) => (
                <TaskRow
                    key={task.id}
                    task={task}
                    highlighted={task.id === highlightedId}
                    running={task.id === runningTaskId}
                    onStart={startTask}
                />
            ))}
        </ul>
    );

    return (
        <ChapterFrame
            id="ch-1"
            minute={CHAPTER_MINUTE}
            eyebrowKey="Timer"
            titleKey="Start from the menu bar."
            descriptionKey="Chronos lives in your macOS menu bar. Search for a task and press Enter to start it. In the app, / searches, Space pauses and ⌘K opens commands. The running time, and a timebox countdown when you set one, stay in the menu bar."
        >
            <div
                ref={ref}
                className="overflow-hidden rounded-[20px] bg-[linear-gradient(160deg,rgba(95,32,135,.35),rgba(20,11,46,.55))] shadow-[0_32px_64px_-32px_rgba(20,11,46,.55),0_0_0_1px_rgba(95,32,135,.08)] dark:shadow-[0_32px_64px_-24px_rgba(0,0,0,.6),0_0_0_1px_rgba(212,196,234,.12)]"
            >
                <div
                    role="group"
                    aria-label={t('macOS menu bar')}
                    className="flex h-8 items-center justify-end gap-3 bg-[rgba(20,11,46,.78)] px-3 text-[13px] text-white backdrop-blur sm:gap-4"
                >
                    <span className="flex min-w-0 items-center gap-1.5 rounded-[5px] bg-white/15 px-1.5 py-0.5">
                        <img
                            src={chronosMark}
                            alt=""
                            aria-hidden
                            className="size-4 shrink-0"
                        />
                        {runningTask && (
                            <span
                                aria-live="off"
                                className="truncate font-medium tabular-nums"
                            >
                                {truncateTitle(runningTask.title)}
                                {' · '}
                                {elapsed}{' '}
                                <span className="text-white/55">
                                    {timeboxLeft}
                                </span>
                                {paused && ` ${PAUSED_SYMBOL}`}
                            </span>
                        )}
                    </span>
                    <Wifi aria-hidden className="hidden size-4 sm:block" />
                    <BatteryFull
                        aria-hidden
                        className="hidden size-4 sm:block"
                    />
                    <span className="shrink-0 font-medium tabular-nums">
                        {format.date(workdayDate(CHAPTER_MINUTE), CLOCK_FORMAT)}
                    </span>
                </div>

                <div className="flex justify-end px-3 pt-2 pb-6 sm:px-6 sm:pb-8">
                    <div className="w-full max-w-[340px] rounded-xl border border-border bg-popover p-1.5 text-popover-foreground shadow-[0_24px_48px_-20px_rgba(20,11,46,.6)]">
                        {runningTask && (
                            <div className="mb-1 flex items-center gap-3 rounded-[6px] bg-muted/60 px-2.5 py-2">
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-[13px] font-semibold">
                                        {runningTask.title}
                                    </p>
                                    <p
                                        aria-live="off"
                                        className="font-mono text-lg font-semibold tabular-nums"
                                    >
                                        {elapsed}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() =>
                                        setPaused((current) => !current)
                                    }
                                    className="inline-flex size-9 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground outline-none hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring"
                                >
                                    {paused ? (
                                        <Play aria-hidden className="size-4" />
                                    ) : (
                                        <Pause aria-hidden className="size-4" />
                                    )}
                                    <span className="sr-only">
                                        {paused ? t('Resume') : t('Pause')}
                                    </span>
                                </button>
                            </div>
                        )}

                        <div className="flex h-9 items-center gap-2 border-b border-border px-2.5 text-[13px]">
                            <Search
                                aria-hidden
                                className="size-4 shrink-0 text-muted-foreground"
                            />
                            <span className="sr-only">
                                {t('Search projects & tasks…')}
                            </span>
                            {query === '' && !typing ? (
                                <span
                                    aria-hidden
                                    className="text-muted-foreground"
                                >
                                    {t('Search projects & tasks…')}
                                </span>
                            ) : (
                                <span className="font-medium">{query}</span>
                            )}
                            {typing && (
                                <span aria-hidden className="landing-caret" />
                            )}
                        </div>

                        <div className="pt-1.5">
                            {query === '' ? (
                                <>
                                    <p className="px-2.5 pt-1 pb-1 text-[11px] font-semibold text-muted-foreground">
                                        {t('Today')}
                                    </p>
                                    {renderRows(todayTasks)}
                                    <p className="px-2.5 pt-2 pb-1 text-[11px] font-semibold text-muted-foreground">
                                        {t('Recently timed')}
                                    </p>
                                    {renderRows(recentTasks)}
                                </>
                            ) : (
                                renderRows(matches)
                            )}
                        </div>

                        <div className="mt-1.5 flex items-center gap-1.5 border-t border-border px-2.5 pt-2 pb-1 text-[11px] text-muted-foreground">
                            <Key>{RETURN_KEY}</Key>
                            <span>{t('Start')}</span>
                        </div>
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-white/10 bg-[rgba(20,11,46,.6)] px-4 py-3 text-xs text-white/80 sm:px-6">
                    <span className="font-semibold text-white">
                        {t('In the app')}
                    </span>
                    <span className="flex items-center gap-1.5">
                        <Key>{SLASH_KEY}</Key>
                        {t('Search')}
                    </span>
                    <span className="flex items-center gap-1.5">
                        <Key>{t('Space')}</Key>
                        {t('Pause')}
                    </span>
                    <span className="flex items-center gap-1.5">
                        <Key>{COMMAND_KEY}</Key>
                        {t('Commands')}
                    </span>
                </div>
            </div>
        </ChapterFrame>
    );
}
