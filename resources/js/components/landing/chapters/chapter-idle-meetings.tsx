import { AppWindow, Check, Video, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import ChapterFrame from '@/components/landing/chapters/chapter-frame';
import { APP_USAGE, projectOf, TASKS } from '@/components/landing/mocks/data';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useInViewOnce } from '@/hooks/use-in-view-once';
import { useReducedMotion } from '@/hooks/use-reduced-motion';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';

type IdleDecision = 'working' | 'not-working';

const IDLE_SECONDS = 12 * 60;
const AUTO_DECIDE_DELAY_MS = 1600;
const IDLE_TASK = TASKS[0];
const TOP_SECONDS = Math.max(...APP_USAGE.map((app) => app.seconds));

const innerCard =
    'rounded-2xl bg-card text-card-foreground shadow-[0_32px_64px_-32px_rgba(20,11,46,.55),0_0_0_1px_rgba(95,32,135,.08)] dark:bg-[rgba(17,26,46,.88)] dark:shadow-[0_32px_64px_-24px_rgba(0,0,0,.6),0_0_0_1px_rgba(212,196,234,.12)]';

/** 12:30 — the idle prompt asks before idle time counts, and apps and meetings fill the dashboard. */
export default function ChapterIdleMeetings() {
    const { t } = useTranslation();
    const format = useFormat();
    const reducedMotion = useReducedMotion();
    const [ref, seen] = useInViewOnce<HTMLDivElement>();
    const [decisionChoice, setDecisionChoice] = useState<IdleDecision | null>(
        null,
    );

    useEffect(() => {
        if (!seen || reducedMotion) {
            return;
        }

        const timer = setTimeout(
            () => setDecisionChoice((current) => current ?? 'working'),
            AUTO_DECIDE_DELAY_MS,
        );

        return () => clearTimeout(timer);
    }, [seen, reducedMotion]);

    const decision = decisionChoice ?? (reducedMotion ? 'working' : null);
    const idleDuration = format.duration(IDLE_SECONDS);
    const barsShown = seen || reducedMotion;

    return (
        <ChapterFrame
            id="ch-3"
            minute={750}
            eyebrowKey="Idle and meetings"
            titleKey="Idle time is your call."
            descriptionKey="After an idle period your admin sets, Chronos asks whether you were working before it counts that time. It knows when you are on a Zoom, Teams, Meet, Slack huddle or Discord call, and your apps and meetings show on your dashboard."
        >
            <div ref={ref} className="grid gap-4 md:grid-cols-[1fr_1fr]">
                <section
                    aria-labelledby="ch-3-idle-title"
                    className={cn(innerCard, 'flex flex-col gap-5 p-6')}
                >
                    <div className="flex flex-col gap-2">
                        <h4
                            id="ch-3-idle-title"
                            className="text-lg leading-snug font-semibold"
                        >
                            {t(
                                'Hi. It seems kind of quiet. Are you still working?',
                            )}
                        </h4>
                        <p className="text-sm text-muted-foreground">
                            {t('Still tracking {{task}} · {{project}}.', {
                                task: IDLE_TASK.title,
                                project: projectOf(IDLE_TASK).name,
                            })}
                        </p>
                    </div>
                    <p className="text-center font-medium tabular-nums">
                        {t("You've been idle for {{duration}}", {
                            duration: idleDuration,
                        })}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            aria-pressed={decision === 'not-working'}
                            onClick={() => setDecisionChoice('not-working')}
                            className={cn(
                                'flex-1 text-muted-foreground uppercase',
                                decision === 'not-working' &&
                                    'ring-2 ring-ring',
                            )}
                        >
                            {t('Not working', { context: 'idle' })}
                        </Button>
                        <Button
                            type="button"
                            aria-pressed={decision === 'working'}
                            onClick={() => setDecisionChoice('working')}
                            className={cn(
                                'flex-1 uppercase',
                                decision === 'working' &&
                                    'ring-2 ring-ring ring-offset-2 ring-offset-card',
                            )}
                        >
                            {t('Working')}
                        </Button>
                    </div>
                    <p
                        aria-live="polite"
                        className="flex min-h-5 items-center justify-center gap-2 text-sm font-semibold"
                    >
                        {decision === 'working' && (
                            <>
                                <Check
                                    aria-hidden
                                    className="size-4 text-success"
                                />
                                {t('{{duration}} kept', {
                                    duration: idleDuration,
                                })}
                            </>
                        )}
                        {decision === 'not-working' && (
                            <>
                                <X
                                    aria-hidden
                                    className="size-4 text-muted-foreground"
                                />
                                {t('{{duration}} not counted', {
                                    duration: idleDuration,
                                })}
                            </>
                        )}
                    </p>
                </section>

                <section
                    aria-labelledby="ch-3-apps-title"
                    className={cn(innerCard, 'p-6')}
                >
                    <div className="flex items-baseline justify-between gap-2">
                        <h4 id="ch-3-apps-title" className="font-semibold">
                            {t('Apps & meetings')}
                        </h4>
                        <span className="text-xs text-muted-foreground">
                            {t('Today')}
                        </span>
                    </div>
                    <ul className="mt-2 flex flex-col">
                        {APP_USAGE.map((app) => {
                            const Icon = app.meeting ? Video : AppWindow;

                            return (
                                <li
                                    key={app.id}
                                    className="flex items-center gap-3 py-2.5"
                                >
                                    <Icon
                                        aria-hidden
                                        className="size-5 shrink-0 text-muted-foreground"
                                    />
                                    <span className="flex min-w-0 basis-2/5 items-center gap-1.5">
                                        <span className="truncate text-sm font-semibold">
                                            {app.name}
                                        </span>
                                        {app.meeting && (
                                            <Badge variant="tint">
                                                {t('Meeting')}
                                            </Badge>
                                        )}
                                    </span>
                                    <span
                                        aria-hidden
                                        className="h-1.5 min-w-8 flex-1 overflow-hidden rounded-[2px] bg-muted"
                                    >
                                        <span
                                            className={cn(
                                                'block h-full min-w-[3px] rounded-[2px] transition-[width] duration-1000 ease-out motion-reduce:transition-none',
                                                app.meeting
                                                    ? 'bg-brand'
                                                    : 'bg-series-1',
                                            )}
                                            style={{
                                                width: barsShown
                                                    ? `${((app.seconds / TOP_SECONDS) * 100).toFixed(3)}%`
                                                    : '0%',
                                            }}
                                        />
                                    </span>
                                    <span className="min-w-[6ch] text-right text-sm font-semibold tabular-nums">
                                        {format.duration(app.seconds)}
                                    </span>
                                </li>
                            );
                        })}
                    </ul>
                </section>
            </div>
        </ChapterFrame>
    );
}
