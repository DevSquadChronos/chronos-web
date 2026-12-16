import { MousePointer2 } from 'lucide-react';
import type {
    KeyboardEvent as ReactKeyboardEvent,
    MouseEvent as ReactMouseEvent,
    RefObject,
} from 'react';
import { useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import type { TrayCommand } from '@/components/landing/hero/tray-command-palette';
import TrayCommandPalette from '@/components/landing/hero/tray-command-palette';
import type { TrayTab } from '@/components/landing/hero/tray-task-list';
import TrayTaskList from '@/components/landing/hero/tray-task-list';
import TrayTimerCard from '@/components/landing/hero/tray-timer-card';
import type { TrayTask } from '@/components/landing/tray/tray-timer-context';
import { useTrayTimer } from '@/components/landing/tray/tray-timer-context';

type TrayDemoProps = {
    readonly searchRef: RefObject<HTMLInputElement | null>;
    /** Now, in milliseconds; null until the page runs in the browser. */
    readonly now: number | null;
};

/**
 * The desktop app's tray popup, working: search tasks by key, name or project, switch between
 * today's and recently timed tasks, start one with a click or Enter, and drive it with the app
 * window's shortcuts (/ search, Space play or pause, ⌘K commands) while focus is inside.
 */
export default function TrayDemo({ searchRef, now }: TrayDemoProps) {
    const { t } = useTranslation();
    const { start, toggle } = useTrayTimer();
    const [query, setQuery] = useState('');
    const [tab, setTab] = useState<TrayTab>('today');
    const [activeIndex, setActiveIndex] = useState(-1);
    const [isPaletteOpen, setIsPaletteOpen] = useState(false);
    const trayRef = useRef<HTMLElement>(null);
    const playRef = useRef<HTMLButtonElement>(null);
    const recentTabRef = useRef<HTMLButtonElement>(null);

    /** Choosing a tab clears the search, so the list always shows the tab that is selected. */
    const selectTab = (value: TrayTab) => {
        setTab(value);
        setQuery('');
        setActiveIndex(-1);
    };

    const startTask = (task: TrayTask) => {
        start(task);
        selectTab('today');
    };

    const closePalette = () => {
        setIsPaletteOpen(false);
        playRef.current?.focus();
    };

    const runCommand = (command: TrayCommand) => {
        setIsPaletteOpen(false);

        if (command === 'toggle') {
            toggle();
            playRef.current?.focus();
        } else if (command === 'search') {
            searchRef.current?.focus();
        } else if (command === 'recent') {
            selectTab('recent');
            recentTabRef.current?.focus();
        } else {
            playRef.current?.focus();
        }
    };

    /**
     * Delegated from the tray's own controls: keys bubble up to the section, so the shortcuts only
     * work while focus is inside the tray.
     */
    const onTrayKey = (event: ReactKeyboardEvent<HTMLElement>) => {
        const target = event.target as HTMLElement;

        if (
            (event.metaKey || event.ctrlKey) &&
            event.key.toLowerCase() === 'k'
        ) {
            event.preventDefault();

            if (isPaletteOpen) {
                closePalette();
            } else {
                setIsPaletteOpen(true);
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

    /** A click on the tray's background focuses it, so its shortcuts work right away. */
    const onTrayMouseDown = (event: ReactMouseEvent<HTMLElement>) => {
        if (!(event.target as HTMLElement).closest('button, input')) {
            trayRef.current?.focus({ preventScroll: true });
        }
    };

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
                onKeyDown={onTrayKey}
                onMouseDown={onTrayMouseDown}
                className="lp-tray relative flex flex-col gap-3.5 rounded-2xl border border-(--lp-hero-line) p-4 text-sm text-(--lp-hero-ink)"
            >
                <TrayTimerCard playRef={playRef} />

                <TrayTaskList
                    searchRef={searchRef}
                    recentTabRef={recentTabRef}
                    query={query}
                    tab={tab}
                    activeIndex={activeIndex}
                    now={now}
                    onQueryChange={setQuery}
                    onTabChange={selectTab}
                    onActiveIndexChange={setActiveIndex}
                    onStartTask={startTask}
                />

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

                {isPaletteOpen && <TrayCommandPalette onCommand={runCommand} />}
            </section>
            <p className="text-[13.5px] text-(--lp-hero-ink-2)">
                {t(
                    "Click inside, then try the app window's shortcuts. Space won't scroll the page while you're in here.",
                )}
            </p>
        </div>
    );
}
