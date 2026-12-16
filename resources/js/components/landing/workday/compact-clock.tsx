import { useTranslation } from 'react-i18next';
import {
    useDayProgressPainter,
    useHeroScrolledPast,
    useWorkdayLabels,
} from '@/components/landing/workday/dock-state';
import { cn } from '@/lib/utils';

/**
 * Below `DOCK_MIN_WIDTH` (1320px): a slim time bar pinned to the top once the hero has scrolled away, with a small
 * analog dial, the time, part of the day, the section being read and the day's progress.
 * Decorative (it repeats the section stamps and headings), so hidden from assistive tech.
 */
export default function CompactClock() {
    const { t } = useTranslation();
    const { clock, phaseKey, sectionKey } = useWorkdayLabels();
    const { barRef, hourHandRef, minuteHandRef } = useDayProgressPainter();
    const isShown = useHeroScrolledPast();

    return (
        <div className={cn('lp-strip', isShown && 'is-on')} aria-hidden>
            <div className="lp-wrap flex items-center gap-3 py-2">
                <span className="lp-mini-dial">
                    <i ref={hourHandRef} className="lp-mini-hour" />
                    <i ref={minuteHandRef} className="lp-mini-minute" />
                </span>
                <span className="lp-mono text-xl font-medium tracking-[-0.03em]">
                    {clock}
                </span>
                <span className="min-w-0 truncate text-sm text-(--lp-ink-2)">
                    {t(phaseKey)}, {t(sectionKey)}
                </span>
            </div>
            <div className="h-0.5 bg-(--lp-line)">
                <span ref={barRef} className="lp-day-bar" />
            </div>
        </div>
    );
}
