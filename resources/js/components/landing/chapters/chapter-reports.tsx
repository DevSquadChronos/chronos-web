import { Mail } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { formatPercentValue } from '@/components/dashboard/company/format';
import ChapterFrame from '@/components/landing/chapters/chapter-frame';
import {
    ALERT,
    EXPECTED_WEEKLY_HOURS,
    TASKS,
    UTILIZATION,
    UTILIZATION_TARGET,
    personOf,
} from '@/components/landing/mocks/data';
import { CLOCK_FORMAT, workdayDate } from '@/components/landing/workday/time';
import { Badge } from '@/components/ui/badge';
import { useInViewOnce } from '@/hooks/use-in-view-once';
import { useReducedMotion } from '@/hooks/use-reduced-motion';
import chronosMark from '@/images/chronos-mark.png';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';

const CHAPTER_MINUTE = 1050;
const SCALE_MAX = 110;
const SUMMARY_MONDAY = new Date(2026, 0, 5);
const SUMMARY_MINUTE = 420;

const CARD =
    'rounded-[20px] bg-card text-card-foreground shadow-[0_32px_64px_-32px_rgba(20,11,46,.55),0_0_0_1px_rgba(95,32,135,.08)] dark:bg-[rgba(17,26,46,.88)] dark:shadow-[0_32px_64px_-24px_rgba(0,0,0,.6),0_0_0_1px_rgba(212,196,234,.12)]';

const INNER_CARD =
    'rounded-2xl bg-card text-card-foreground shadow-[0_32px_64px_-32px_rgba(20,11,46,.55),0_0_0_1px_rgba(95,32,135,.08)] dark:bg-[rgba(17,26,46,.88)] dark:shadow-[0_32px_64px_-24px_rgba(0,0,0,.6),0_0_0_1px_rgba(212,196,234,.12)]';

/** The three flags of the weekly team summary email, with sample counts. */
const SUMMARY_FLAGS = [
    { id: 'no-tracking', labelKey: 'No tracking', count: 1 },
    { id: 'below-target', labelKey: 'Below target', count: 2 },
    { id: 'high-manual-time', labelKey: 'High manual time', count: 1 },
] as const;

function scaled(percent: number): string {
    return `${((Math.min(percent, SCALE_MAX) / SCALE_MAX) * 100).toFixed(3)}%`;
}

function UtilizationCard({ active }: { readonly active: boolean }) {
    const { t } = useTranslation();
    const reduced = useReducedMotion();
    const format = useFormat();
    const expectedSeconds = EXPECTED_WEEKLY_HOURS * 3600;

    return (
        <section className={cn(CARD, 'p-5 sm:p-6')}>
            <header className="flex flex-col gap-0.5">
                <h4 className="text-base font-semibold">
                    {t('Utilization by member')}
                </h4>
                <p className="text-[13px]/[18px] font-medium text-muted-foreground">
                    {t('Tracked hours vs expected hours')}
                </p>
            </header>

            <ul className="mt-5 flex flex-col gap-3.5">
                {UTILIZATION.map((row, index) => {
                    const person = personOf(row.personId);
                    const isOver = row.percent > 100;
                    const firstName = person.name.split(' ')[0];

                    return (
                        <li
                            key={row.personId}
                            className="flex flex-col gap-1.5"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="text-sm font-semibold text-foreground">
                                    {firstName}{' '}
                                    <span className="font-mono text-xs font-medium text-muted-foreground">
                                        {t('{{tracked}} of {{expected}}', {
                                            tracked: format.duration(
                                                (expectedSeconds *
                                                    row.percent) /
                                                    100,
                                                'compact',
                                            ),
                                            expected: format.duration(
                                                expectedSeconds,
                                                'compact',
                                            ),
                                        })}
                                    </span>
                                </p>
                                {isOver ? (
                                    <Badge
                                        variant="tint"
                                        className="bg-warning/10 text-warning dark:bg-warning/14 dark:text-warning"
                                    >
                                        <span
                                            aria-hidden="true"
                                            className="size-1.5 rounded-full bg-current"
                                        />
                                        {t('Over capacity')}
                                    </Badge>
                                ) : null}
                            </div>
                            <div className="flex items-center gap-3">
                                <div
                                    className="relative h-2 flex-1 rounded-full bg-muted"
                                    aria-hidden="true"
                                >
                                    <div
                                        className={cn(
                                            'h-full rounded-full',
                                            isOver
                                                ? 'bg-warning'
                                                : 'bg-series-1',
                                            !reduced &&
                                                'transition-[width] duration-700 ease-out',
                                        )}
                                        style={{
                                            width: active
                                                ? scaled(row.percent)
                                                : '0%',
                                            transitionDelay: `${index * 80}ms`,
                                        }}
                                    />
                                    <div
                                        className="absolute -top-1 -bottom-1 w-px border-l border-dashed border-foreground/60"
                                        style={{
                                            left: scaled(UTILIZATION_TARGET),
                                        }}
                                    />
                                </div>
                                <span className="w-12 text-right text-sm font-semibold tabular-nums">
                                    {formatPercentValue(row.percent)}
                                </span>
                            </div>
                        </li>
                    );
                })}
            </ul>

            <div className="mt-5 flex flex-wrap items-center gap-x-5 gap-y-2 text-[13px]/[18px] font-medium text-muted-foreground">
                <span className="flex items-center gap-2">
                    <span
                        aria-hidden="true"
                        className="size-2 rounded-full bg-series-1"
                    />
                    {t('Tracked')}
                </span>
                <span className="flex items-center gap-2">
                    <span
                        aria-hidden="true"
                        className="size-2 rounded-full bg-warning"
                    />
                    {t('Over capacity')}
                </span>
                <span className="flex items-center gap-2">
                    <span
                        aria-hidden="true"
                        className="w-4 border-t border-dashed border-foreground/60"
                    />
                    {t('Target {{percent}}% of expected hours', {
                        percent: UTILIZATION_TARGET,
                    })}
                </span>
            </div>
        </section>
    );
}

function AlertNotification({ active }: { readonly active: boolean }) {
    const { t } = useTranslation();
    const reduced = useReducedMotion();
    const format = useFormat();
    const task = TASKS.find((item) => item.id === ALERT.taskId) ?? TASKS[0];

    return (
        <div
            role="status"
            aria-label={t('Hours on a task')}
            className={cn(
                INNER_CARD,
                'grid grid-cols-[36px_minmax(0,1fr)] gap-3 px-4 py-3',
                !active && 'invisible',
                active &&
                    !reduced &&
                    'animate-in delay-300 duration-500 fill-mode-backwards fade-in slide-in-from-bottom-4',
            )}
        >
            <img
                src={chronosMark}
                alt=""
                className="size-9 rounded-lg bg-oxford object-contain p-1"
            />
            <div className="flex min-w-0 flex-col gap-0.5">
                <div className="flex justify-between gap-2 text-[13px]/[18px] font-medium text-muted-foreground">
                    <span>Chronos</span>
                    <time className="font-mono tabular-nums">
                        {format.date(workdayDate(CHAPTER_MINUTE), CLOCK_FORMAT)}
                    </time>
                </div>
                <p className="truncate text-sm/5 font-semibold text-foreground">
                    {t('Hours on a task')}
                </p>
                <p className="text-[13px]/[18px] font-medium text-pretty wrap-break-word text-body">
                    {t(
                        'You have added {{hours}} to {{task}}. Check the description is still accurate.',
                        {
                            hours: format.duration(
                                ALERT.hoursLimit * 3600,
                                'compact',
                            ),
                            task: task.jiraKey ?? task.title,
                        },
                    )}
                </p>
            </div>
        </div>
    );
}

function SummaryEmail() {
    const { t } = useTranslation();
    const format = useFormat();

    return (
        <section className={cn(INNER_CARD, 'flex flex-col gap-3 px-4 py-4')}>
            <header className="flex items-start gap-3">
                <span
                    aria-hidden="true"
                    className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-brand/10 text-brand"
                >
                    <Mail className="size-4" />
                </span>
                <div className="flex min-w-0 flex-col gap-0.5">
                    <h4 className="text-sm/5 font-semibold text-foreground">
                        {t('Weekly team summary')}
                    </h4>
                    <p className="text-[13px]/[18px] font-medium text-muted-foreground first-letter:uppercase">
                        {format.date(SUMMARY_MONDAY, { weekday: 'long' })}
                        {' · '}
                        <time className="font-mono tabular-nums">
                            {format.date(
                                workdayDate(SUMMARY_MINUTE),
                                CLOCK_FORMAT,
                            )}
                        </time>
                    </p>
                </div>
            </header>
            <ul className="flex flex-col divide-y divide-border border-t border-border">
                {SUMMARY_FLAGS.map((flag) => (
                    <li
                        key={flag.id}
                        className="flex items-center justify-between gap-3 pt-2 text-[13px]/[18px] font-medium not-last:pb-2"
                    >
                        <span className="flex items-center gap-2 text-foreground">
                            <span
                                aria-hidden="true"
                                className="size-1.5 rounded-full bg-warning"
                            />
                            {t(flag.labelKey)}
                        </span>
                        <span className="text-muted-foreground tabular-nums">
                            {t('{{count}} people', { count: flag.count })}
                        </span>
                    </li>
                ))}
            </ul>
        </section>
    );
}

/** Chapter 6, 17:30: utilisation against target, an alert on task hours and the Monday team summary email. */
export default function ChapterReports() {
    const [ref, seen] = useInViewOnce<HTMLDivElement>();
    const reduced = useReducedMotion();
    const active = seen || reduced;

    return (
        <ChapterFrame
            id="ch-6"
            minute={CHAPTER_MINUTE}
            eyebrowKey="Reports and alerts"
            titleKey="Know where the week went."
            descriptionKey="See utilization against each member's expected hours and monthly targets. Alerts fire when someone adds a set number of hours to a task, when tracked time reaches a share of its estimate, or when idle time passes a share of the day. Every Monday, a weekly team summary email flags no tracking, below target and high manual time."
        >
            <div ref={ref} className="flex flex-col gap-4">
                <UtilizationCard active={active} />
                <div className="grid gap-4 sm:grid-cols-2">
                    <AlertNotification active={active} />
                    <SummaryEmail />
                </div>
            </div>
        </ChapterFrame>
    );
}
