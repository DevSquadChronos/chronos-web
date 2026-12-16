import { MousePointer2, Pause, Play, Search } from 'lucide-react';
import type {
    KeyboardEvent as ReactKeyboardEvent,
    ReactNode,
    RefObject,
} from 'react';
import { useEffect, useId, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import type { TrayTask } from '@/components/landing/tray/tray-timer-context';
import {
    formatCountdown,
    formatElapsed,
    useTrayTimer,
} from '@/components/landing/tray/tray-timer-context';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';

type TrayTab = 'today' | 'recent';

type TrayDemoProps = {
    readonly searchRef: RefObject<HTMLInputElement | null>;
    /** Now, in milliseconds; null until the page runs in the browser. */
    readonly now: number | null;
};

const DAY_MS = 86_400_000;

const taskLabel = (task: TrayTask) =>
    task.key ? `${task.key} ${task.name}` : task.name;

function matchingTasks(
    tasks: readonly TrayTask[],
    query: string,
    tab: TrayTab,
): readonly TrayTask[] {
    const needle = query.trim().toLowerCase();

    return tasks.filter((task) => {
        if (needle) {
            return (
                taskLabel(task).toLowerCase().includes(needle) ||
                task.project.toLowerCase().includes(needle)
            );
        }

        return tab === 'today'
            ? task.todaySeconds > 0
            : task.todaySeconds === 0;
    });
}

/**
 * The desktop app's tray popup, working: search tasks by key, name or project, switch between
 * today's and recently timed tasks, start one with a click or Enter, and drive it with the app
 * window's shortcuts (/ search, Space play or pause, ⌘K commands) while focus is inside.
 */
export default function TrayDemo({ searchRef, now }: TrayDemoProps) {
    const { t } = useTranslation();
    const format = useFormat();
    const { tasks, current, running, start, toggle } = useTrayTimer();
    const [query, setQuery] = useState('');
    const [tab, setTab] = useState<TrayTab>('today');
    const [activeIndex, setActiveIndex] = useState(-1);
    const [isPaletteOpen, setIsPaletteOpen] = useState(false);
    const trayRef = useRef<HTMLElement>(null);
    const listRef = useRef<HTMLUListElement>(null);
    const playRef = useRef<HTMLButtonElement>(null);
    const recentTabRef = useRef<HTMLButtonElement>(null);
    const paletteRef = useRef<HTMLDivElement>(null);
    const ids = useId();
    const todayTabId = `${ids}-today`;
    const recentTabId = `${ids}-recent`;
    const listId = `${ids}-list`;
    const searchId = `${ids}-search`;

    const visibleTasks = matchingTasks(tasks, query, tab);

    const startTask = (task: TrayTask) => {
        start(task);
        setQuery('');
        setActiveIndex(-1);
        setTab('today');
    };

    const openPalette = () => setIsPaletteOpen(true);

    const closePalette = () => {
        setIsPaletteOpen(false);
        playRef.current?.focus();
    };

    const runCommand = (command: 'toggle' | 'search' | 'recent' | 'close') => {
        setIsPaletteOpen(false);

        if (command === 'toggle') {
            toggle();
            playRef.current?.focus();
        } else if (command === 'search') {
            searchRef.current?.focus();
        } else if (command === 'recent') {
            setTab('recent');
            recentTabRef.current?.focus();
        } else {
            playRef.current?.focus();
        }
    };

    const handleTrayKey = (event: KeyboardEvent) => {
        const target = event.target as HTMLElement;

        if (
            (event.metaKey || event.ctrlKey) &&
            event.key.toLowerCase() === 'k'
        ) {
            event.preventDefault();

            if (isPaletteOpen) {
                closePalette();
            } else {
                openPalette();
            }

            return;
        }

        if (event.key === 'Escape' && isPaletteOpen) {
            event.preventDefault();
            closePalette();

            return;
        }

        if (event.key === '/' && target !== searchRef.current) {
            event.preventDefault();
            searchRef.current?.focus();
        } else if (event.key === ' ' && !target.closest('input, button')) {
            event.preventDefault();
            toggle();
        }
    };

    const keyHandler = useRef(handleTrayKey);

    useEffect(() => {
        keyHandler.current = handleTrayKey;
    });

    useEffect(() => {
        const tray = trayRef.current;

        if (!tray) {
            return;
        }

        const onKeyDown = (event: KeyboardEvent) => keyHandler.current(event);
        const onMouseDown = (event: MouseEvent) => {
            if (!(event.target as HTMLElement).closest('button, input')) {
                tray.focus({ preventScroll: true });
            }
        };

        tray.addEventListener('keydown', onKeyDown);
        tray.addEventListener('mousedown', onMouseDown);

        return () => {
            tray.removeEventListener('keydown', onKeyDown);
            tray.removeEventListener('mousedown', onMouseDown);
        };
    }, []);

    useEffect(() => {
        if (isPaletteOpen) {
            paletteRef.current?.querySelector('button')?.focus();
        }
    }, [isPaletteOpen]);

    useEffect(() => {
        const list = listRef.current;
        const row = list?.children[activeIndex] as HTMLElement | undefined;

        if (!list || !row) {
            return;
        }

        if (row.offsetTop < list.scrollTop) {
            list.scrollTop = row.offsetTop;
        } else if (
            row.offsetTop + row.offsetHeight >
            list.scrollTop + list.clientHeight
        ) {
            list.scrollTop =
                row.offsetTop + row.offsetHeight - list.clientHeight;
        }
    }, [activeIndex]);

    const onSearchKey = (event: ReactKeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActiveIndex((index) =>
                Math.min(visibleTasks.length - 1, index + 1),
            );
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActiveIndex((index) => Math.max(0, index - 1));
        } else if (event.key === 'Enter') {
            event.preventDefault();

            const pick = visibleTasks[Math.max(0, activeIndex)];

            if (pick) {
                startTask(pick);
            }
        } else if (event.key === 'Escape' && !isPaletteOpen) {
            setQuery('');
            setActiveIndex(-1);
        }
    };

    const recentLabel = (task: TrayTask): string => {
        if (!task.recent || now === null) {
            return '';
        }

        const duration = format.duration(task.recent.seconds, 'compact');

        if (task.recent.daysAgo === 1) {
            return t('{{duration}} yesterday', { duration });
        }

        return t('{{duration}} on {{weekday}}', {
            duration,
            weekday: format.date(now - task.recent.daysAgo * DAY_MS, {
                weekday: 'long',
            }),
        });
    };

    const taskMeta = (task: TrayTask): string =>
        task.timeboxSeconds === null
            ? task.project
            : t('{{project}}, timebox {{duration}}', {
                  project: task.project,
                  duration: format.duration(task.timeboxSeconds),
              });

    const timebox = current.timeboxSeconds;
    const timeLeft = timebox === null ? 0 : timebox - current.todaySeconds;
    const timeboxFill =
        timebox === null
            ? 0
            : Math.min(100, (current.todaySeconds / timebox) * 100);

    let timeboxLabel = t('No timebox on this task');

    if (timebox !== null && current.timeboxMode === 'pause') {
        timeboxLabel = t(
            'Timebox {{duration}}, pauses the timer at the limit',
            {
                duration: format.duration(timebox),
            },
        );
    } else if (timebox !== null) {
        timeboxLabel = t('Timebox {{duration}}, notifies at the limit', {
            duration: format.duration(timebox),
        });
    }

    let timeboxLeft = ' ';

    if (timebox !== null) {
        timeboxLeft =
            timeLeft > 0
                ? t('{{time}} left', { time: formatCountdown(timeLeft) })
                : t('Limit reached');
    }

    const tabClasses =
        'lp-live-ctl h-[30px] flex-1 rounded-lg border-0 bg-transparent text-[13px] font-bold text-(--lp-hero-ink-2) hover:text-(--lp-hero-ink) aria-selected:bg-(--lp-tray-soft-2) aria-selected:text-(--lp-hero-ink)';

    return (
        <div className="relative flex min-w-0 flex-col gap-3 max-[900px]:max-w-[460px]">
            <div className="flex justify-end">
                <span className="lp-try">
                    <MousePointer2 aria-hidden className="size-[13px]" />
                    {t('Interactive')}
                </span>
            </div>
            <section
                ref={trayRef}
                tabIndex={-1}
                aria-label={t('Interactive demo of the Chronos tray popup')}
                className="lp-tray relative flex flex-col gap-3.5 rounded-2xl border border-(--lp-hero-line) p-4 text-sm text-(--lp-hero-ink)"
            >
                <div className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3.5 gap-y-1 rounded-xl bg-(--lp-tray-soft) p-3.5">
                    <div className="min-w-0">
                        <span className="lp-mono block font-extrabold">
                            {current.key ?? t('Internal task')}
                        </span>
                        <span className="block truncate text-(--lp-hero-ink-2)">
                            {`${current.name}, ${current.project}`}
                        </span>
                    </div>
                    <span className="lp-mono col-start-1 text-[clamp(30px,3.6vw,40px)] leading-[1.1] tracking-[-0.03em] text-(--lp-tray-strong)">
                        {formatElapsed(current.todaySeconds)}
                    </span>
                    <button
                        ref={playRef}
                        type="button"
                        aria-pressed={running}
                        aria-label={
                            running ? t('Pause timer') : t('Resume timer')
                        }
                        onClick={toggle}
                        className={cn(
                            'lp-live-ctl col-start-2 row-span-2 row-start-1 grid size-[52px] place-items-center rounded-full border-0',
                            running
                                ? 'bg-(--lp-cta-bg) text-(--lp-cta-ink)'
                                : 'bg-(--lp-tray-soft-2) text-(--lp-hero-ink)',
                        )}
                    >
                        {running ? (
                            <Pause
                                aria-hidden
                                className="size-[22px]"
                                fill="currentColor"
                            />
                        ) : (
                            <Play
                                aria-hidden
                                className="size-[22px]"
                                fill="currentColor"
                            />
                        )}
                    </button>
                    <div className="col-span-2 mt-2 flex flex-col gap-1.5">
                        <div className="flex min-h-5 justify-between gap-2 text-[12.5px] text-(--lp-hero-ink-2)">
                            <span className="min-w-0 truncate">
                                {timeboxLabel}
                            </span>
                            <span className="lp-mono flex-none text-(--lp-live)">
                                {timeboxLeft}
                            </span>
                        </div>
                        <div className="h-1 overflow-hidden rounded bg-(--lp-tray-soft-2)">
                            <div
                                className="h-full rounded bg-(--lp-live)"
                                style={{ width: `${timeboxFill.toFixed(3)}%` }}
                            />
                        </div>
                    </div>
                </div>

                <div className="relative">
                    <Search
                        aria-hidden
                        className="pointer-events-none absolute top-[11px] left-[11px] size-[18px] text-(--lp-hero-ink-2)"
                    />
                    <label htmlFor={searchId} className="sr-only">
                        {t('Search tasks')}
                    </label>
                    <input
                        ref={searchRef}
                        id={searchId}
                        type="search"
                        autoComplete="off"
                        placeholder={t('Search tasks')}
                        aria-controls={listId}
                        value={query}
                        onChange={(event) => {
                            setQuery(event.target.value);
                            setActiveIndex(0);
                        }}
                        onKeyDown={onSearchKey}
                        className="lp-tray-search h-10 w-full rounded-[10px] border border-(--lp-hero-line) bg-(--lp-tray-input) pr-10 pl-9 text-sm text-(--lp-hero-ink) placeholder:text-(--lp-hero-ink-2)"
                    />
                    <kbd aria-hidden className="absolute top-[9px] right-[9px]">
                        /
                    </kbd>
                </div>

                <div
                    role="tablist"
                    aria-label={t('Task lists')}
                    className="flex gap-1 rounded-[10px] bg-(--lp-tray-soft) p-[3px]"
                >
                    <button
                        id={todayTabId}
                        type="button"
                        role="tab"
                        aria-selected={tab === 'today'}
                        aria-controls={listId}
                        onClick={() => {
                            setTab('today');
                            setActiveIndex(-1);
                        }}
                        className={tabClasses}
                    >
                        {t('Today')}
                    </button>
                    <button
                        ref={recentTabRef}
                        id={recentTabId}
                        type="button"
                        role="tab"
                        aria-selected={tab === 'recent'}
                        aria-controls={listId}
                        onClick={() => {
                            setTab('recent');
                            setActiveIndex(-1);
                        }}
                        className={tabClasses}
                    >
                        {t('Recently timed')}
                    </button>
                </div>

                <div
                    id={listId}
                    role="tabpanel"
                    aria-labelledby={tab === 'today' ? todayTabId : recentTabId}
                >
                    <ul
                        ref={listRef}
                        className="m-0 flex h-[186px] list-none flex-col gap-0.5 overflow-y-auto overscroll-contain p-0"
                    >
                        {visibleTasks.length === 0 ? (
                            <li className="px-2.5 py-3.5 text-(--lp-hero-ink-2)">
                                {t(
                                    'No task matches that search. Try a Jira key or a project name.',
                                )}
                            </li>
                        ) : (
                            visibleTasks.map((task, position) => (
                                <li key={task.id}>
                                    <button
                                        type="button"
                                        onClick={() => startTask(task)}
                                        className={cn(
                                            'lp-live-ctl grid w-full grid-cols-[minmax(0,1fr)_auto] items-center gap-3 rounded-[9px] border-0 bg-transparent px-2.5 py-[9px] text-left hover:bg-(--lp-tray-soft)',
                                            position === activeIndex &&
                                                'bg-(--lp-tray-soft)',
                                            task.id === current.id &&
                                                'shadow-[inset_2px_0_0_var(--lp-live)]',
                                        )}
                                    >
                                        <span className="flex min-w-0 flex-col">
                                            <span className="sr-only">
                                                {t('Start timer:')}
                                            </span>
                                            <span className="truncate font-bold">
                                                {taskLabel(task)}
                                            </span>
                                            <span className="truncate text-[12.5px] text-(--lp-hero-ink-2)">
                                                {taskMeta(task)}
                                            </span>
                                        </span>
                                        <span className="lp-mono text-[13px] text-(--lp-hero-ink-2)">
                                            {task.todaySeconds > 0
                                                ? format.duration(
                                                      task.todaySeconds,
                                                  )
                                                : recentLabel(task)}
                                        </span>
                                    </button>
                                </li>
                            ))
                        )}
                    </ul>
                </div>

                <div
                    aria-label={t('Keyboard shortcuts from the app window')}
                    className="flex flex-wrap gap-x-3.5 gap-y-2 border-t border-(--lp-hero-line) pt-3 text-[12.5px] text-(--lp-hero-ink-2)"
                >
                    <span className="inline-flex items-center gap-1.5">
                        <kbd>/</kbd>
                        {t('search')}
                    </span>
                    <span className="inline-flex items-center gap-1.5">
                        <kbd>{t('Enter')}</kbd>
                        {t('start')}
                    </span>
                    <span className="inline-flex items-center gap-1.5">
                        <kbd>{t('Space')}</kbd>
                        {t('play or pause')}
                    </span>
                    <span className="inline-flex items-center gap-1.5">
                        <kbd>⌘K</kbd>
                        {t('commands')}
                    </span>
                </div>

                {isPaletteOpen && (
                    <div
                        ref={paletteRef}
                        role="dialog"
                        aria-label={t('Command palette')}
                        className="lp-tray-palette absolute inset-3 z-[4] flex flex-col gap-2 rounded-xl border border-(--lp-live) p-3"
                    >
                        <p className="text-[12.5px] text-(--lp-hero-ink-2)">
                            {t('Command palette')}
                        </p>
                        <ul className="m-0 flex list-none flex-col gap-0.5 p-0">
                            <li>
                                <PaletteButton
                                    onClick={() => runCommand('toggle')}
                                >
                                    {running
                                        ? t('Pause timer')
                                        : t('Resume timer')}
                                </PaletteButton>
                            </li>
                            <li>
                                <PaletteButton
                                    onClick={() => runCommand('search')}
                                >
                                    {t('Search tasks')}
                                </PaletteButton>
                            </li>
                            <li>
                                <PaletteButton
                                    onClick={() => runCommand('recent')}
                                >
                                    {t('Show recently timed')}
                                </PaletteButton>
                            </li>
                            <li>
                                <PaletteButton
                                    onClick={() => runCommand('close')}
                                >
                                    {t('Close')}
                                </PaletteButton>
                            </li>
                        </ul>
                    </div>
                )}
            </section>
            <p className="text-[13.5px] text-(--lp-hero-ink-2)">
                {t(
                    "Click inside, then try the app window's shortcuts. Space won't scroll the page while you're in here.",
                )}
            </p>
        </div>
    );
}

function PaletteButton({
    onClick,
    children,
}: {
    readonly onClick: () => void;
    readonly children: ReactNode;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            className="lp-live-ctl w-full rounded-lg border-0 bg-transparent p-2.5 text-left font-semibold hover:bg-(--lp-tray-soft) focus-visible:bg-(--lp-tray-soft)"
        >
            {children}
        </button>
    );
}
