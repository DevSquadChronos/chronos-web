import { BatteryMedium, Hourglass, Wifi } from 'lucide-react';
import type { CSSProperties, RefObject } from 'react';
import { useTranslation } from 'react-i18next';
import { AppMenus, TrayMenu } from '@/components/landing/hero/menu-bar-menus';
import {
    formatCountdown,
    formatElapsed,
    useTrayTimer,
} from '@/components/landing/tray/tray-timer-context';
import { CLOCK_FORMAT, workdayDate } from '@/components/landing/workday/time';
import { useWorkdayMinute } from '@/components/landing/workday/workday-context';
import chronosMark from '@/images/chronos-mark.png';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';

type MenuBarProps = {
    readonly searchRef: RefObject<HTMLInputElement | null>;
    /** Now, in milliseconds; null until the page runs in the browser. */
    readonly now: number | null;
};

/**
 * A macOS menu bar across the top of the hero. The application menus open like the desktop app's,
 * and the Chronos item shows the shared demo timer and opens the desktop tray menu; the clock
 * follows the time of day the page has scrolled to.
 */
export default function MenuBar({ searchRef, now }: MenuBarProps) {
    const { t } = useTranslation();
    const format = useFormat();
    const { current, running } = useTrayTimer();
    const minute = useWorkdayMinute();
    const clock = format.date(workdayDate(minute), CLOCK_FORMAT);
    const weekday =
        now === null ? null : format.date(now, { weekday: 'short' });
    const timeLeft =
        current.timeboxSeconds === null
            ? null
            : current.timeboxSeconds - current.todaySeconds;

    return (
        <div className="lp-menubar relative z-[3] flex h-[34px] items-center justify-between gap-3 border-b border-(--lp-hero-line) pr-(--lp-gutter-r) pl-(--lp-gutter) text-[13px] font-semibold max-[640px]:justify-end">
            <div className="flex min-w-0 items-center gap-1 text-(--lp-hero-ink-2) max-[640px]:hidden">
                <AppMenus />
            </div>
            <div className="flex min-w-0 items-center gap-3.5 text-(--lp-hero-ink-2)">
                <TrayMenu
                    triggerLabel={t('Chronos menu in the menu bar')}
                    onOpenChronos={() => searchRef.current?.focus()}
                    trigger={
                        <>
                            <span
                                aria-hidden
                                className="lp-mark text-[13px]"
                                style={
                                    {
                                        '--lp-mark-image': `url(${chronosMark})`,
                                    } as CSSProperties
                                }
                            />
                            <span className="font-sans font-extrabold">
                                {current.key ?? current.name}
                            </span>
                            <span
                                className={cn(
                                    'transition-opacity',
                                    !running && 'opacity-55',
                                )}
                            >
                                {formatElapsed(current.todaySeconds)}
                            </span>
                            {timeLeft !== null && (
                                <span className="inline-flex items-center gap-[3px] text-(--lp-live)">
                                    <Hourglass
                                        aria-hidden
                                        className="size-[11px]"
                                    />
                                    {formatCountdown(timeLeft)}
                                </span>
                            )}
                        </>
                    }
                />
                <Wifi
                    aria-hidden
                    className="size-[15px] flex-none max-[640px]:hidden"
                />
                <BatteryMedium
                    aria-hidden
                    className="size-[15px] flex-none max-[640px]:hidden"
                />
                <span
                    aria-hidden
                    className="lp-mono whitespace-nowrap max-[640px]:hidden"
                >
                    {weekday === null ? clock : `${weekday} ${clock}`}
                </span>
            </div>
        </div>
    );
}
