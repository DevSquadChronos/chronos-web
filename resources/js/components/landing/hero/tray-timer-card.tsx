import { Pause, Play } from 'lucide-react';
import type { RefObject } from 'react';
import { useTranslation } from 'react-i18next';
import {
    formatCountdown,
    formatElapsed,
    useTrayTimer,
} from '@/components/landing/tray/tray-timer-context';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';

/**
 * The top of the tray popup: the running task, its elapsed time, the play or pause button and the
 * timebox bar with the time left.
 */
export default function TrayTimerCard({
    playRef,
}: {
    readonly playRef: RefObject<HTMLButtonElement | null>;
}) {
    const { t } = useTranslation();
    const format = useFormat();
    const { current, running, toggle } = useTrayTimer();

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

    let timeboxLeft = ' ';

    if (timebox !== null) {
        timeboxLeft =
            timeLeft > 0
                ? t('{{time}} left', { time: formatCountdown(timeLeft) })
                : t('Limit reached');
    }

    return (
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
                aria-label={running ? t('Pause timer') : t('Resume timer')}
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
                    <span className="min-w-0 truncate">{timeboxLabel}</span>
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
    );
}
