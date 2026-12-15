import { CalendarDays, Check, Plus, SquareKanban, Users } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import ChapterFrame from '@/components/landing/chapters/chapter-frame';
import { useElapsedLabel } from '@/components/landing/chapters/chapter-timer-elapsed';
import {
    CALENDAR_EVENT,
    ME,
    PROJECTS,
    projectOf,
    TASKS,
} from '@/components/landing/mocks/data';
import { CLOCK_FORMAT, workdayDate } from '@/components/landing/workday/time';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { useInViewOnce } from '@/hooks/use-in-view-once';
import { useReducedMotion } from '@/hooks/use-reduced-motion';
import { useTicker } from '@/hooks/use-ticker';
import chronosMark from '@/images/chronos-mark.png';
import { useFormat } from '@/lib/format';
import { integrations } from '@/lib/integrations';
import { cn } from '@/lib/utils';

const AUTO_START_DELAY_MS = 1000;
const AUTO_CREATE_DELAY_MS = 2600;
const JIRA_TASK =
    TASKS.find((task) => task.jiraKey === 'CHRONOS-482') ?? TASKS[0];
const EVENT_PROJECT =
    PROJECTS.find((project) => project.id === CALENDAR_EVENT.projectId) ??
    PROJECTS[0];
const LIVE_INTEGRATIONS = integrations.filter(
    (integration) => !integration.comingSoon,
);

const innerCard =
    'rounded-2xl bg-card text-card-foreground shadow-[0_32px_64px_-32px_rgba(20,11,46,.55),0_0_0_1px_rgba(95,32,135,.08)] dark:bg-[rgba(17,26,46,.88)] dark:shadow-[0_32px_64px_-24px_rgba(0,0,0,.6),0_0_0_1px_rgba(212,196,234,.12)]';

/** 10:15 — a Jira issue starts its Chronos task, and a calendar meeting becomes a task. */
export default function ChapterJiraCalendar() {
    const { t } = useTranslation();
    const format = useFormat();
    const elapsedLabel = useElapsedLabel();
    const reducedMotion = useReducedMotion();
    const [ref, seen] = useInViewOnce<HTMLDivElement>();
    const [timerChoice, setTimerChoice] = useState<boolean | null>(null);
    const [taskCreated, setTaskCreated] = useState(false);
    const [sessionSeconds, setSessionSeconds] = useState(0);

    useEffect(() => {
        if (!seen || reducedMotion) {
            return;
        }

        const startTimer = setTimeout(
            () => setTimerChoice((current) => current ?? true),
            AUTO_START_DELAY_MS,
        );
        const createTask = setTimeout(
            () => setTaskCreated(true),
            AUTO_CREATE_DELAY_MS,
        );

        return () => {
            clearTimeout(startTimer);
            clearTimeout(createTask);
        };
    }, [seen, reducedMotion]);

    const running = timerChoice ?? reducedMotion;
    const created = taskCreated || reducedMotion;
    const project = projectOf(JIRA_TASK);

    useTicker(() => setSessionSeconds((seconds) => seconds + 1), 1000, running);

    const eventStart = format.date(
        workdayDate(CALENDAR_EVENT.start),
        CLOCK_FORMAT,
    );
    const eventEnd = format.date(workdayDate(CALENDAR_EVENT.end), CLOCK_FORMAT);

    return (
        <ChapterFrame
            id="ch-2"
            minute={615}
            eyebrowKey="Integrations"
            titleKey="Your Jira issues, ready to track."
            descriptionKey="Link your Jira projects to Chronos projects and their issues become tasks, key included. The Chronos for Jira app adds a Start Chronos timer button to the issue. Google Calendar meetings show up next to your time, and you can turn them into tasks."
        >
            <div ref={ref} className="flex flex-col gap-4">
                <div className="grid gap-4 md:grid-cols-[1.15fr_1fr]">
                    <section
                        aria-label={t('Jira issue')}
                        className={cn(innerCard, 'flex flex-col gap-4 p-5')}
                    >
                        <div className="flex flex-wrap items-center gap-2 text-xs">
                            <SquareKanban
                                aria-hidden
                                className="size-4 text-[#2563eb]"
                            />
                            <span className="font-mono font-semibold text-muted-foreground">
                                {JIRA_TASK.jiraKey}
                            </span>
                            <Badge variant="tint">{t('In progress')}</Badge>
                        </div>
                        <h4 className="text-lg leading-snug font-bold">
                            {JIRA_TASK.title}
                        </h4>
                        <div className="flex items-center gap-2 text-sm">
                            <span className="text-muted-foreground">
                                {t('Assignee')}
                            </span>
                            <Avatar className="size-6">
                                <AvatarFallback className="text-[10px] font-semibold">
                                    {ME.initials}
                                </AvatarFallback>
                            </Avatar>
                            <span className="font-medium">{ME.name}</span>
                        </div>
                        <button
                            type="button"
                            aria-pressed={running}
                            onClick={() => setTimerChoice(!running)}
                            className={cn(
                                'inline-flex h-9 items-center gap-2 self-start rounded-[6px] px-3 text-sm font-semibold transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2',
                                running
                                    ? 'bg-[#0b4fd1] text-white shadow-[inset_0_0_0_2px_rgba(255,255,255,.25)]'
                                    : 'bg-[#0c66e4] text-white hover:bg-[#0055cc]',
                            )}
                        >
                            <img
                                src={chronosMark}
                                alt=""
                                aria-hidden
                                className="size-4"
                            />
                            {t('Start Chronos timer')}
                            {running && (
                                <span
                                    aria-hidden
                                    className="size-2 rounded-full bg-electric shadow-[0_0_8px_rgba(83,244,255,.9)] motion-safe:animate-pulse"
                                />
                            )}
                        </button>
                    </section>

                    <div className="flex flex-col gap-4">
                        <section
                            aria-label={t('Chronos task')}
                            className={cn(
                                innerCard,
                                'flex items-center gap-3 p-4',
                            )}
                        >
                            <span
                                aria-hidden
                                className="h-10 w-1 shrink-0 rounded-full"
                                style={{ backgroundColor: project.color }}
                            />
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-sm font-semibold">
                                    {JIRA_TASK.title}
                                </p>
                                <p className="flex items-center gap-1.5 truncate text-xs text-muted-foreground">
                                    <span className="font-mono font-semibold">
                                        {JIRA_TASK.jiraKey}
                                    </span>
                                    <span aria-hidden>·</span>
                                    <span className="truncate">
                                        {project.name}
                                    </span>
                                </p>
                            </div>
                            <div className="flex shrink-0 flex-col items-end gap-1">
                                <span
                                    aria-live="off"
                                    className="font-mono text-sm font-semibold tabular-nums"
                                >
                                    {running
                                        ? elapsedLabel(
                                              JIRA_TASK.trackedToday +
                                                  sessionSeconds,
                                          )
                                        : format.duration(
                                              JIRA_TASK.trackedToday +
                                                  sessionSeconds,
                                          )}
                                </span>
                                {running && (
                                    <Badge variant="green">
                                        {t('Running')}
                                    </Badge>
                                )}
                            </div>
                        </section>

                        <section
                            aria-label={t('Google Calendar')}
                            className={cn(innerCard, 'flex flex-col gap-3 p-4')}
                        >
                            <p className="flex items-center gap-1.5 text-xs font-semibold text-muted-foreground">
                                <CalendarDays aria-hidden className="size-4" />
                                {t('Google Calendar')}
                            </p>
                            <div>
                                <p className="text-sm font-semibold">
                                    {CALENDAR_EVENT.title}
                                </p>
                                <p className="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground">
                                    <span className="tabular-nums">
                                        {eventStart}–{eventEnd}
                                    </span>
                                    <span className="flex items-center gap-1">
                                        <Users
                                            aria-hidden
                                            className="size-3.5"
                                        />
                                        {t('{{count}} guests', {
                                            count: CALENDAR_EVENT.guests,
                                        })}
                                    </span>
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-3">
                                <button
                                    type="button"
                                    aria-disabled={created}
                                    onClick={() => setTaskCreated(true)}
                                    className="inline-flex h-8 items-center gap-1.5 rounded-full border border-border px-3 text-xs font-semibold outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring aria-disabled:cursor-default aria-disabled:opacity-60 aria-disabled:hover:bg-transparent"
                                >
                                    <Plus aria-hidden className="size-3.5" />
                                    {t('Create task')}
                                </button>
                                <p
                                    aria-live="polite"
                                    className="flex items-center gap-2 text-xs font-semibold"
                                >
                                    {created && (
                                        <>
                                            <Check
                                                aria-hidden
                                                className="size-4 text-success"
                                            />
                                            {t('Task created in {{project}}', {
                                                project: EVENT_PROJECT.name,
                                            })}
                                        </>
                                    )}
                                </p>
                            </div>
                        </section>
                    </div>
                </div>

                <div
                    className={cn(
                        innerCard,
                        'flex flex-wrap items-center gap-2 p-4',
                    )}
                >
                    <span className="mr-1 text-xs font-bold tracking-[.14em] text-brand uppercase">
                        {t('Works with')}
                    </span>
                    <ul className="flex flex-wrap gap-2">
                        {LIVE_INTEGRATIONS.map((integration) => {
                            const Icon = integration.icon;

                            return (
                                <li
                                    key={integration.id}
                                    className="inline-flex items-center gap-1.5 rounded-full border border-border bg-muted/50 px-3 py-1 text-xs font-semibold"
                                >
                                    <Icon aria-hidden className="size-3.5" />
                                    {t(integration.nameKey)}
                                </li>
                            );
                        })}
                    </ul>
                </div>
            </div>
        </ChapterFrame>
    );
}
