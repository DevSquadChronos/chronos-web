import { useTranslation } from 'react-i18next';
import {
    TIMELINE_SEGMENTS,
    TIMELINE_TICKS,
    timelinePercent,
} from '@/components/landing/hero/timeline-scale';
import {
    CLOCK_FORMAT,
    trackedMinutesAt,
    workdayDate,
} from '@/components/landing/workday/time';
import { DAY_END_MINUTE } from '@/components/landing/workday/workday-context';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';

const TRACKED_SECONDS = trackedMinutesAt(DAY_END_MINUTE) * 60;

/** Today's tracked intervals as a bar, with the day's total. */
export default function HeroTimelineCard({
    className,
}: {
    readonly className?: string;
}) {
    const { t } = useTranslation();
    const format = useFormat();

    return (
        <figure
            className={cn(
                'rounded-2xl border border-[rgba(212,196,234,.18)] bg-[rgba(17,26,46,.86)] p-2 text-left shadow-[0_30px_60px_-24px_rgba(0,0,0,.7)] backdrop-blur-[14px]',
                className,
            )}
        >
            <figcaption className="flex items-center gap-1.5 px-2 pt-1 pb-2 text-xs font-semibold text-[#C9CBD8]">
                <span className="size-1.5 rounded-full bg-electric" />
                {t("Today's timeline")}
            </figcaption>
            <div className="rounded-xl bg-white/[.04] px-4 pt-3.5 pb-4 text-white shadow-[inset_0_0_0_1px_rgba(212,196,234,.12)]">
                <p className="flex items-baseline gap-2">
                    <span className="text-[22px] font-extrabold tracking-[-.02em] tabular-nums">
                        {format.duration(TRACKED_SECONDS)}
                    </span>
                    <span className="text-xs text-[#B8BCCB]">
                        {t('Tracked')}
                    </span>
                </p>
                <div
                    aria-hidden
                    className="relative mt-3 h-3.5 overflow-hidden rounded bg-white/[.08]"
                >
                    {TIMELINE_SEGMENTS.map((segment) => (
                        <span
                            key={segment.key}
                            className="absolute inset-y-0 rounded-[3px] bg-[linear-gradient(90deg,#7a34ad,#a77be0)] shadow-[inset_-2px_0_0_#53f4ff]"
                            style={{
                                left: `${segment.left}%`,
                                width: `${segment.width}%`,
                            }}
                        />
                    ))}
                </div>
                <div
                    aria-hidden
                    className="relative mt-1.5 h-3.5 font-mono text-[10px] text-[#8E93A8]"
                >
                    {TIMELINE_TICKS.map((minute) => (
                        <span
                            key={minute}
                            className="absolute -translate-x-1/2 first:translate-x-0 last:-translate-x-full"
                            style={{ left: `${timelinePercent(minute)}%` }}
                        >
                            {format.date(workdayDate(minute), CLOCK_FORMAT)}
                        </span>
                    ))}
                </div>
            </div>
        </figure>
    );
}
