import { useId, useState } from 'react';
import { useTranslation } from 'react-i18next';
import ChapterFrame from '@/components/landing/chapters/chapter-frame';
import { ACTIVITY_SLOTS, ME } from '@/components/landing/mocks/data';
import { CLOCK_FORMAT, workdayDate } from '@/components/landing/workday/time';
import { Switch } from '@/components/ui/switch';
import { useInViewOnce } from '@/hooks/use-in-view-once';
import { useReducedMotion } from '@/hooks/use-reduced-motion';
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
    { id: 'shot-1', screen: 'editor', minute: 920 },
    { id: 'shot-2', screen: 'dashboard', minute: 930 },
] as const;

/** Code lines in the editor mock: indent and width in percent, and a colour slot. */
const EDITOR_LINES = [
    { id: 'l1', indent: 0, width: 46, tone: 'keyword' },
    { id: 'l2', indent: 8, width: 62, tone: 'text' },
    { id: 'l3', indent: 8, width: 38, tone: 'string' },
    { id: 'l4', indent: 16, width: 54, tone: 'text' },
    { id: 'l5', indent: 16, width: 30, tone: 'keyword' },
    { id: 'l6', indent: 8, width: 44, tone: 'text' },
    { id: 'l7', indent: 0, width: 18, tone: 'keyword' },
    { id: 'l8', indent: 0, width: 0, tone: 'text' },
    { id: 'l9', indent: 0, width: 52, tone: 'comment' },
    { id: 'l10', indent: 8, width: 66, tone: 'text' },
    { id: 'l11', indent: 8, width: 34, tone: 'string' },
] as const;

const EDITOR_TONES = {
    keyword: 'bg-[#c4a7e7]',
    text: 'bg-[#9aa3b8]',
    string: 'bg-[#8bd5ca]',
    comment: 'bg-[#5b6078]',
} as const;

/** Bar heights (percent) in the dashboard mock chart. */
const DASHBOARD_BARS = [
    { id: 'b1', height: 48 },
    { id: 'b2', height: 72 },
    { id: 'b3', height: 60 },
    { id: 'b4', height: 86 },
    { id: 'b5', height: 40 },
    { id: 'b6', height: 68 },
    { id: 'b7', height: 78 },
] as const;

/** A drawn code editor: no text, only shapes, so no real work or person is shown. */
function EditorScreen() {
    return (
        <div className="flex size-full bg-[#1e2030]">
            <div className="flex w-[14%] flex-col gap-1 bg-[#181926] p-1">
                <span className="h-1 w-3/4 rounded-full bg-[#494d64]" />
                <span className="h-1 w-1/2 rounded-full bg-[#494d64]" />
                <span className="h-1 w-2/3 rounded-full bg-[#8aadf4]" />
                <span className="h-1 w-1/2 rounded-full bg-[#494d64]" />
            </div>
            <div className="flex flex-1 flex-col gap-[3px] p-1.5">
                <div className="mb-0.5 flex gap-1">
                    <span className="h-1.5 w-8 rounded-sm bg-[#363a4f]" />
                    <span className="h-1.5 w-6 rounded-sm bg-[#24273a]" />
                </div>
                {EDITOR_LINES.map((line) => (
                    <span
                        key={line.id}
                        className={cn(
                            'block h-[3px] rounded-full',
                            line.width > 0 && EDITOR_TONES[line.tone],
                        )}
                        style={{
                            marginLeft: `${line.indent}%`,
                            width: `${line.width}%`,
                        }}
                    />
                ))}
            </div>
        </div>
    );
}

/** A drawn analytics dashboard: sidebar, metric cards and a bar chart, shapes only. */
function DashboardScreen() {
    return (
        <div className="flex size-full bg-[#f6f4f9]">
            <div className="flex w-[16%] flex-col gap-1 bg-tekhelet p-1">
                <span className="mb-0.5 size-2 rounded-sm bg-white/80" />
                <span className="h-1 w-3/4 rounded-full bg-white/70" />
                <span className="h-1 w-2/3 rounded-full bg-white/35" />
                <span className="h-1 w-3/4 rounded-full bg-white/35" />
                <span className="h-1 w-1/2 rounded-full bg-white/35" />
            </div>
            <div className="flex flex-1 flex-col gap-1.5 p-1.5">
                <span className="h-1.5 w-1/3 rounded-full bg-[#0e172a]/70" />
                <div className="grid grid-cols-3 gap-1">
                    <span className="h-4 rounded-sm bg-white shadow-[0_0_0_1px_#e6e0ee]" />
                    <span className="h-4 rounded-sm bg-white shadow-[0_0_0_1px_#e6e0ee]" />
                    <span className="h-4 rounded-sm bg-[#0e172a]" />
                </div>
                <div className="flex flex-1 items-end gap-1 rounded-sm bg-white p-1 shadow-[0_0_0_1px_#e6e0ee]">
                    {DASHBOARD_BARS.map((bar) => (
                        <span
                            key={bar.id}
                            className="flex-1 rounded-t-[1px] bg-tekhelet-2/80"
                            style={{ height: `${bar.height}%` }}
                        />
                    ))}
                </div>
            </div>
        </div>
    );
}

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
                            <div
                                role="img"
                                aria-label={t('Screencast at {{time}}', {
                                    time: clock(shot.minute),
                                })}
                                className="aspect-[16/10] overflow-hidden bg-muted"
                            >
                                <div
                                    className={cn(
                                        'size-full transition-[filter] duration-300 motion-reduce:transition-none',
                                        isBlurred && 'blur-[3px] saturate-[.8]',
                                    )}
                                >
                                    {shot.screen === 'editor' ? (
                                        <EditorScreen />
                                    ) : (
                                        <DashboardScreen />
                                    )}
                                </div>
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
