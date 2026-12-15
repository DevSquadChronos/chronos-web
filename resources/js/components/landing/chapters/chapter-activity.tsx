import { useId, useState } from 'react';
import { useTranslation } from 'react-i18next';
import ChapterFrame from '@/components/landing/chapters/chapter-frame';
import { ACTIVITY_SLOTS, ME } from '@/components/landing/mocks/data';
import { CLOCK_FORMAT, workdayDate } from '@/components/landing/workday/time';
import { Switch } from '@/components/ui/switch';
import { useInViewOnce } from '@/hooks/use-in-view-once';
import { useReducedMotion } from '@/hooks/use-reduced-motion';
import screencastOne from '@/images/landing/screencast-1.webp';
import screencastTwo from '@/images/landing/screencast-2.webp';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';

const SLOTS_START_MINUTE = 840;
const SLOT_MINUTES = 10;
const LOW_ACTIVITY_PERCENT = 40;
const AXIS_MINUTES = [840, 900, 960] as const;

const SLOTS = ACTIVITY_SLOTS.map((percent, index) => ({
    minute: SLOTS_START_MINUTE + index * SLOT_MINUTES,
    percent,
}));

const AVERAGE_PERCENT =
    ACTIVITY_SLOTS.reduce((sum, percent) => sum + percent, 0) /
    ACTIVITY_SLOTS.length;

const SHOTS = [
    { id: 'shot-1', src: screencastOne, minute: 920, width: 640, height: 401 },
    { id: 'shot-2', src: screencastTwo, minute: 930, width: 640, height: 384 },
] as const;

export default function ChapterActivity() {
    return (
        <ChapterFrame
            id="ch-5"
            minute={940}
            eyebrowKey="Activity"
            titleKey="Activity and screencasts, on your terms."
            descriptionKey="Chronos records keyboard and mouse activity levels and takes screencasts every 5, 10 or 15 minutes, as your admin sets. Admins can blur them, and members can delete their own when the organization allows it, with a short undo."
        >
            <ActivityCard />
        </ChapterFrame>
    );
}

function ActivityCard() {
    const { t } = useTranslation();
    const format = useFormat();
    const reducedMotion = useReducedMotion();
    const [ref, seen] = useInViewOnce<HTMLDivElement>();
    const [isBlurred, setIsBlurred] = useState(true);
    const switchId = useId();
    const hasGrown = reducedMotion || seen;
    const clock = (minute: number) =>
        format.date(workdayDate(minute), CLOCK_FORMAT);

    return (
        <div
            ref={ref}
            className="grid overflow-hidden rounded-[20px] bg-card text-card-foreground shadow-[0_32px_64px_-32px_rgba(20,11,46,.55),0_0_0_1px_rgba(95,32,135,.08)] md:grid-cols-[minmax(0,1fr)_260px] dark:bg-[rgba(17,26,46,.88)] dark:shadow-[0_32px_64px_-24px_rgba(0,0,0,.6),0_0_0_1px_rgba(212,196,234,.12)]"
        >
            <div className="border-b border-border p-4 sm:p-6 md:border-r md:border-b-0">
                <p className="text-xs font-bold tracking-[.12em] text-brand uppercase">
                    {ME.name}
                    {' · '}
                    {t('Today')}
                </p>
                <p className="mt-2 flex items-baseline gap-2">
                    <span className="text-4xl font-semibold tracking-[-.02em] text-foreground tabular-nums">
                        {format.number(AVERAGE_PERCENT / 100, {
                            style: 'percent',
                            maximumFractionDigits: 0,
                        })}
                    </span>
                    <span className="text-sm text-muted-foreground">
                        {t('average activity')}
                    </span>
                </p>
                <div
                    role="img"
                    aria-label={t('Activity from {{start}} to {{end}}', {
                        start: clock(SLOTS_START_MINUTE),
                        end: clock(
                            SLOTS_START_MINUTE + SLOTS.length * SLOT_MINUTES,
                        ),
                    })}
                    className="mt-5 grid h-[120px] grid-cols-12 items-end gap-1.5"
                >
                    {SLOTS.map((slot, position) => (
                        <span
                            key={slot.minute}
                            className={cn(
                                'block rounded-t-[3px] transition-[height] duration-700 ease-out motion-reduce:transition-none',
                                slot.percent < LOW_ACTIVITY_PERCENT
                                    ? 'bg-warning'
                                    : 'bg-chart-4',
                            )}
                            style={{
                                height: hasGrown ? `${slot.percent}%` : '0%',
                                transitionDelay: `${position * 50}ms`,
                            }}
                        />
                    ))}
                </div>
                <div
                    aria-hidden
                    className="mt-2 flex justify-between font-mono text-[11px] text-muted-foreground"
                >
                    {AXIS_MINUTES.map((minute) => (
                        <span key={minute}>{clock(minute)}</span>
                    ))}
                </div>
            </div>

            <div className="flex flex-col gap-3 p-4 sm:p-6">
                <p className="text-xs font-bold tracking-[.12em] text-brand uppercase">
                    {t('Screencasts')}
                </p>
                <div className="grid grid-cols-2 gap-2">
                    {SHOTS.map((shot) => (
                        <figure
                            key={shot.id}
                            className="relative overflow-hidden rounded-2xl border border-border bg-card"
                        >
                            <div className="aspect-[16/10] overflow-hidden bg-muted">
                                <img
                                    src={shot.src}
                                    alt={t('Screencast at {{time}}', {
                                        time: clock(shot.minute),
                                    })}
                                    width={shot.width}
                                    height={shot.height}
                                    loading="lazy"
                                    decoding="async"
                                    className={cn(
                                        'size-full object-cover object-top-left transition-[filter] duration-300 motion-reduce:transition-none',
                                        isBlurred && 'blur-[6px] saturate-[.8]',
                                    )}
                                />
                            </div>
                            <figcaption className="absolute bottom-1 left-1 rounded-[3px] bg-[rgba(15,23,42,.72)] px-1 font-mono text-[10px] leading-4 text-white">
                                {clock(shot.minute)}
                            </figcaption>
                        </figure>
                    ))}
                </div>
                <div className="mt-2 flex items-center justify-between gap-3">
                    <label
                        htmlFor={switchId}
                        className="cursor-pointer text-sm font-medium text-body"
                    >
                        {t('Blur screencasts')}
                    </label>
                    <Switch
                        id={switchId}
                        checked={isBlurred}
                        onCheckedChange={setIsBlurred}
                    />
                </div>
                <p className="text-xs text-muted-foreground">
                    {t('Every 10 minutes · set by your admin')}
                </p>
            </div>
        </div>
    );
}
