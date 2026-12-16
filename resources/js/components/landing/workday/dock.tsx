import { useTranslation } from 'react-i18next';
import CompactClock from '@/components/landing/workday/compact-clock';
import {
    useDayProgressPainter,
    useIsDockWide,
    useWorkdayLabels,
} from '@/components/landing/workday/dock-state';
import PocketWatch from '@/components/landing/workday/pocket-watch';
import { cn } from '@/lib/utils';

/**
 * The workday dock. From 1320px a fixed panel beside the content with the pocket watch, the time,
 * part of the day, the section being read and the day's progress, shown from the top of the page.
 * Below 1320px the compact time bar takes its place. Both follow the scroll
 * timeline and are decorative (the sections carry the same time and names as text).
 */
export default function WorkdayDock() {
    const { t } = useTranslation();
    const { clock, phaseKey, sectionKey } = useWorkdayLabels();
    const { barRef } = useDayProgressPainter();
    const isWide = useIsDockWide();
    const isOn = isWide;

    return (
        <>
            <CompactClock />
            <aside className={cn('lp-dock', isOn && 'is-on')} aria-hidden>
                <PocketWatch active={isOn} />
                <div className="lp-dock-card">
                    <div className="lp-mono text-[40px] leading-none font-medium tracking-[-0.04em]">
                        {clock}
                    </div>
                    <p className="mt-2 text-sm font-bold text-(--lp-ink)">
                        {t(phaseKey)}
                    </p>
                    <p className="text-[13px] text-(--lp-ink-3)">
                        {t(sectionKey)}
                    </p>
                    <div className="mt-3 h-[3px] overflow-hidden rounded-[3px] bg-(--lp-line)">
                        <span ref={barRef} className="lp-day-bar" />
                    </div>
                </div>
            </aside>
        </>
    );
}
