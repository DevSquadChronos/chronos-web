import { Search } from 'lucide-react';
import type {
    Dispatch,
    KeyboardEvent as ReactKeyboardEvent,
    RefObject,
    SetStateAction,
} from 'react';
import { useEffect, useId, useRef } from 'react';
import { useTranslation } from 'react-i18next';
import type { TrayTask } from '@/components/landing/tray/tray-timer-context';
import {
    taskLabel,
    useTrayTimer,
} from '@/components/landing/tray/tray-timer-context';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';

export type TrayTab = 'today' | 'recent';

const TRAY_TABS: readonly TrayTab[] = ['today', 'recent'];

const TAB_KEYS: Readonly<Record<TrayTab, string>> = {
    today: 'Today',
    recent: 'Recently timed',
};

const DAY_MS = 86_400_000;

const TAB_CLASSES =
    'lp-live-ctl h-[30px] flex-1 rounded-lg border-0 bg-transparent text-[13px] font-bold text-(--lp-hero-ink-2) hover:text-(--lp-hero-ink) aria-selected:bg-(--lp-tray-soft-2) aria-selected:text-(--lp-hero-ink)';

/** A search matches every task by key, name or project; without one, the tab picks the list. */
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

type TrayTaskListProps = {
    readonly searchRef: RefObject<HTMLInputElement | null>;
    readonly recentTabRef: RefObject<HTMLButtonElement | null>;
    readonly query: string;
    readonly tab: TrayTab;
    /** The row the arrow keys highlight, or -1 for none. */
    readonly activeIndex: number;
    /** Now, in milliseconds; null until the page runs in the browser. */
    readonly now: number | null;
    readonly onQueryChange: (query: string) => void;
    readonly onTabChange: (tab: TrayTab) => void;
    readonly onActiveIndexChange: Dispatch<SetStateAction<number>>;
    readonly onStartTask: (task: TrayTask) => void;
};

/**
 * The search box, the Today and Recently timed tabs and the task list. The search box is a
 * combobox over the list: the arrow keys highlight a row and Enter starts it.
 */
export default function TrayTaskList({
    searchRef,
    recentTabRef,
    query,
    tab,
    activeIndex,
    now,
    onQueryChange,
    onTabChange,
    onActiveIndexChange,
    onStartTask,
}: TrayTaskListProps) {
    const { t } = useTranslation();
    const format = useFormat();
    const { tasks, current } = useTrayTimer();
    const todayTabRef = useRef<HTMLButtonElement>(null);
    const listRef = useRef<HTMLUListElement>(null);
    const ids = useId();
    const panelId = `${ids}-panel`;
    const listboxId = `${ids}-listbox`;
    const searchId = `${ids}-search`;
    const tabId = (value: TrayTab) => `${ids}-${value}`;
    const optionId = (task: TrayTask) => `${ids}-option-${task.id}`;
    const tabRefs = { today: todayTabRef, recent: recentTabRef };

    const visibleTasks = matchingTasks(tasks, query, tab);
    const activeTask = visibleTasks[activeIndex];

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
            onActiveIndexChange((index) =>
                Math.min(visibleTasks.length - 1, index + 1),
            );
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            onActiveIndexChange((index) => Math.max(0, index - 1));
        } else if (event.key === 'Enter') {
            event.preventDefault();

            const pick = visibleTasks[Math.max(0, activeIndex)];

            if (pick) {
                onStartTask(pick);
            }
        } else if (event.key === 'Escape') {
            onQueryChange('');
            onActiveIndexChange(-1);
        }
    };

    const onTabKey = (event: ReactKeyboardEvent<HTMLButtonElement>) => {
        const position = TRAY_TABS.indexOf(tab);
        const targets: Partial<Record<string, TrayTab>> = {
            ArrowRight: TRAY_TABS[(position + 1) % TRAY_TABS.length],
            ArrowLeft:
                TRAY_TABS[(position - 1 + TRAY_TABS.length) % TRAY_TABS.length],
            Home: TRAY_TABS[0],
            End: TRAY_TABS[TRAY_TABS.length - 1],
        };
        const next = targets[event.key];

        if (!next) {
            return;
        }

        event.preventDefault();
        onTabChange(next);
        tabRefs[next].current?.focus();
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

    return (
        <>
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
                    role="combobox"
                    autoComplete="off"
                    placeholder={t('Search tasks')}
                    aria-autocomplete="list"
                    aria-controls={listboxId}
                    aria-expanded={visibleTasks.length > 0}
                    aria-activedescendant={
                        activeTask ? optionId(activeTask) : undefined
                    }
                    value={query}
                    onChange={(event) => {
                        onQueryChange(event.target.value);
                        onActiveIndexChange(0);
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
                {TRAY_TABS.map((value) => (
                    <button
                        key={value}
                        ref={tabRefs[value]}
                        id={tabId(value)}
                        type="button"
                        role="tab"
                        aria-selected={tab === value}
                        aria-controls={panelId}
                        tabIndex={tab === value ? 0 : -1}
                        onClick={() => onTabChange(value)}
                        onKeyDown={onTabKey}
                        className={TAB_CLASSES}
                    >
                        {t(TAB_KEYS[value])}
                    </button>
                ))}
            </div>

            <div id={panelId} role="tabpanel" aria-labelledby={tabId(tab)}>
                {visibleTasks.length === 0 ? (
                    <p className="h-[186px] px-2.5 py-3.5 text-(--lp-hero-ink-2)">
                        {t(
                            'No task matches that search. Try a Jira key or a project name.',
                        )}
                    </p>
                ) : (
                    <ul
                        ref={listRef}
                        id={listboxId}
                        role="listbox"
                        aria-labelledby={tabId(tab)}
                        className="m-0 flex h-[186px] list-none flex-col gap-0.5 overflow-y-auto overscroll-contain p-0"
                    >
                        {visibleTasks.map((task, position) => (
                            <li
                                key={task.id}
                                id={optionId(task)}
                                role="option"
                                aria-selected={position === activeIndex}
                                onClick={() => onStartTask(task)}
                                className={cn(
                                    'lp-live-ctl grid w-full cursor-pointer grid-cols-[minmax(0,1fr)_auto] items-center gap-3 rounded-[9px] px-2.5 py-[9px] text-left hover:bg-(--lp-tray-soft)',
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
                                        ? format.duration(task.todaySeconds)
                                        : recentLabel(task)}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}
