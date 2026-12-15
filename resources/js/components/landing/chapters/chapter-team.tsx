import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import ChapterFrame from '@/components/landing/chapters/chapter-frame';
import type { MockPerson } from '@/components/landing/mocks/data';
import {
    EXPECTED_WEEKLY_HOURS,
    PEOPLE,
    PTO_REQUEST,
    personOf,
} from '@/components/landing/mocks/data';
import { CLOCK_FORMAT, workdayDate } from '@/components/landing/workday/time';
import { Badge } from '@/components/ui/badge';
import UserAvatar from '@/components/user-avatar';
import { useInViewOnce } from '@/hooks/use-in-view-once';
import { useIsClient } from '@/hooks/use-is-client';
import { useReducedMotion } from '@/hooks/use-reduced-motion';
import { useNow } from '@/hooks/use-ticker';
import { AVATAR_INITIALS_CLASSES } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { describeTimezone, resolveBrowserTimezone } from '@/lib/timezones';
import { cn } from '@/lib/utils';

const DAY_MINUTES = 1440;
const WORKDAY_START = 540;
const WORKDAY_END = 1080;
const AXIS_MINUTES = [0, 360, 720, 1080, 1440] as const;
const APPROVAL_DELAY_MS = 1400;

const CARD_CLASSES =
    'overflow-hidden rounded-[20px] bg-card text-card-foreground shadow-[0_32px_64px_-32px_rgba(20,11,46,.55),0_0_0_1px_rgba(95,32,135,.08)] dark:bg-[rgba(17,26,46,.88)] dark:shadow-[0_32px_64px_-24px_rgba(0,0,0,.6),0_0_0_1px_rgba(212,196,234,.12)]';

const ROW_GRID =
    'grid grid-cols-[minmax(0,1fr)_auto] items-center gap-4 px-4 sm:grid-cols-[minmax(0,190px)_minmax(0,1fr)_auto] sm:px-6';

type Segment = { readonly start: number; readonly end: number };

type PersonClock = {
    readonly label: string;
    readonly isWorking: boolean;
    readonly segments: readonly Segment[];
};

function wrapMinute(minute: number): number {
    return ((minute % DAY_MINUTES) + DAY_MINUTES) % DAY_MINUTES;
}

/** Local clock, working state and the 09:00–18:00 workday shifted into the viewer's time zone. */
function personClock(
    person: MockPerson,
    now: Date,
    locale: string,
    label: string,
): PersonClock {
    const parts = new Intl.DateTimeFormat(locale, {
        timeZone: person.timeZone,
        hour: 'numeric',
        minute: 'numeric',
        hourCycle: 'h23',
    }).formatToParts(now);
    const part = (type: 'hour' | 'minute') =>
        Number(parts.find((item) => item.type === type)?.value ?? 0);
    const personMinute = (part('hour') % 24) * 60 + part('minute');
    const viewerMinute = now.getHours() * 60 + now.getMinutes();
    const offset = wrapMinute(personMinute - viewerMinute + 720) - 720;
    const start = wrapMinute(WORKDAY_START - offset);
    const end = start + (WORKDAY_END - WORKDAY_START);
    const segments =
        end > DAY_MINUTES
            ? [
                  { start, end: DAY_MINUTES },
                  { start: 0, end: end - DAY_MINUTES },
              ]
            : [{ start, end }];

    return {
        label,
        isWorking: personMinute >= WORKDAY_START && personMinute < WORKDAY_END,
        segments,
    };
}

function percentOfDay(minute: number): string {
    return `${((minute / DAY_MINUTES) * 100).toFixed(3)}%`;
}

export default function ChapterTeam() {
    return (
        <ChapterFrame
            id="ch-4"
            minute={840}
            eyebrowKey="Distributed team"
            titleKey="One team, many time zones."
            descriptionKey="See who is working right now, each in their own time zone. Set weekly expected hours for every member and handle time off requests with approvals."
        >
            <div className="flex flex-col gap-4">
                <WorkingNowCard />
                <TimeOffRequestCard />
            </div>
        </ChapterFrame>
    );
}

function WorkingNowCard() {
    const { t } = useTranslation();
    const format = useFormat();
    const now = useNow(30_000);
    const viewerZone = now === null ? null : resolveBrowserTimezone();

    const clocks =
        now === null
            ? null
            : PEOPLE.map((person) => {
                  const date = new Date(now);

                  return personClock(
                      person,
                      date,
                      format.locale,
                      format.date(date, {
                          timeZone: person.timeZone,
                          hour: '2-digit',
                          minute: '2-digit',
                          hourCycle: 'h23',
                      }),
                  );
              });
    const workingCount =
        clocks?.filter((clock) => clock.isWorking).length ?? null;
    const nowDate = now === null ? null : new Date(now);
    const viewerMinute =
        nowDate === null
            ? null
            : nowDate.getHours() * 60 + nowDate.getMinutes();

    return (
        <section aria-labelledby="ch-4-working-now" className={CARD_CLASSES}>
            <header className="flex flex-wrap items-center justify-between gap-2 border-b border-divider px-4 py-4 sm:px-6">
                <h4
                    id="ch-4-working-now"
                    className="text-base font-semibold text-foreground"
                >
                    {t('Working now')}
                </h4>
                <p className="text-xs text-muted-foreground">
                    {t('Shown in your time zone')}
                    {viewerZone !== null && (
                        <span className="font-mono">
                            {' · '}
                            {describeTimezone(viewerZone)}
                        </span>
                    )}
                </p>
            </header>

            <div
                aria-hidden
                className={cn(
                    ROW_GRID,
                    'pt-3 pb-1 font-mono text-[11px] text-muted-foreground',
                )}
            >
                <span />
                <span className="hidden justify-between sm:flex">
                    {AXIS_MINUTES.map((minute) => (
                        <span key={minute}>
                            {format.date(workdayDate(minute), CLOCK_FORMAT)}
                        </span>
                    ))}
                </span>
                <span />
            </div>

            <ul aria-live="off">
                {PEOPLE.map((person, position) => {
                    const clock = clocks?.[position] ?? null;

                    return (
                        <li
                            key={person.id}
                            className={cn(
                                ROW_GRID,
                                'h-[60px] border-t border-divider first:border-t-0',
                            )}
                        >
                            <span className="flex min-w-0 items-center gap-3">
                                <span className="relative flex shrink-0">
                                    <UserAvatar
                                        user={{ name: person.name }}
                                        className="size-8"
                                        fallbackClassName={cn(
                                            AVATAR_INITIALS_CLASSES,
                                            'text-[11px]',
                                        )}
                                    />
                                    <span
                                        aria-hidden
                                        className={cn(
                                            'absolute -right-px -bottom-px size-2 rounded-full ring-2 ring-card',
                                            clock?.isWorking
                                                ? 'bg-success'
                                                : 'bg-muted-foreground',
                                        )}
                                    />
                                </span>
                                <span className="flex min-w-0 flex-col gap-0.5">
                                    <span className="truncate text-sm font-medium text-foreground">
                                        {person.name}
                                    </span>
                                    <span className="truncate text-xs text-muted-foreground">
                                        {person.city}
                                        {' · '}
                                        <span className="font-mono tabular-nums">
                                            {clock?.label ?? '--:--'}
                                        </span>
                                    </span>
                                </span>
                            </span>

                            <span
                                aria-hidden
                                className="relative hidden h-5 rounded-sm bg-muted sm:block"
                            >
                                {clock?.segments.map((segment) => (
                                    <span
                                        key={segment.start}
                                        className="absolute inset-y-0 rounded-sm bg-[#d9cdea] dark:bg-thistle/40"
                                        style={{
                                            left: percentOfDay(segment.start),
                                            width: percentOfDay(
                                                segment.end - segment.start,
                                            ),
                                        }}
                                    />
                                ))}
                                {viewerMinute !== null && (
                                    <span
                                        className="absolute -inset-y-1.5 w-0.5 rounded-full bg-foreground"
                                        style={{
                                            left: percentOfDay(viewerMinute),
                                        }}
                                    />
                                )}
                            </span>

                            <span className="justify-self-end">
                                {clock === null ? (
                                    <span className="block h-5 w-16 animate-pulse rounded-full bg-muted" />
                                ) : (
                                    <Badge
                                        variant={
                                            clock.isWorking
                                                ? 'green'
                                                : 'neutral'
                                        }
                                    >
                                        {clock.isWorking
                                            ? t('Tracking')
                                            : t('Offline')}
                                    </Badge>
                                )}
                            </span>
                        </li>
                    );
                })}
            </ul>

            <footer className="flex flex-wrap justify-between gap-3 border-t border-border px-4 py-4 text-sm text-muted-foreground sm:px-6">
                <span aria-live="off">
                    {workingCount === null ? (
                        <span className="inline-block h-4 w-32 animate-pulse rounded bg-muted align-middle" />
                    ) : (
                        t('{{count}} of {{total}} working now', {
                            count: workingCount,
                            total: PEOPLE.length,
                        })
                    )}
                </span>
                <span>
                    {t('{{hours}}h expected per week', {
                        hours: format.number(EXPECTED_WEEKLY_HOURS),
                    })}
                </span>
            </footer>
        </section>
    );
}

function TimeOffRequestCard() {
    const { t } = useTranslation();
    const format = useFormat();
    const isClient = useIsClient();
    const reducedMotion = useReducedMotion();
    const [ref, seen] = useInViewOnce<HTMLElement>();
    const [timerFired, setTimerFired] = useState(false);
    const person = personOf(PTO_REQUEST.personId);
    const approver = personOf(PTO_REQUEST.approverId);
    const isApproved = reducedMotion || timerFired;

    useEffect(() => {
        if (!seen || reducedMotion) {
            return;
        }

        const timer = setTimeout(() => setTimerFired(true), APPROVAL_DELAY_MS);

        return () => clearTimeout(timer);
    }, [seen, reducedMotion]);

    const dayLabel = (offsetDays: number) => {
        const date = new Date();

        date.setDate(date.getDate() + offsetDays);

        return format.date(date, { month: 'short', day: 'numeric' });
    };

    return (
        <section
            ref={ref}
            aria-labelledby="ch-4-time-off"
            className={cn(CARD_CLASSES, 'max-w-[440px] rounded-2xl p-4 sm:p-5')}
        >
            <h4
                id="ch-4-time-off"
                className="text-xs font-bold tracking-[.12em] text-brand uppercase"
            >
                {t('Time off')}
            </h4>
            <div className="mt-3 flex items-center justify-between gap-3">
                <span className="flex min-w-0 items-center gap-3">
                    <UserAvatar
                        user={{ name: person.name }}
                        className="size-8 shrink-0"
                        fallbackClassName={cn(
                            AVATAR_INITIALS_CLASSES,
                            'text-[11px]',
                        )}
                    />
                    <span className="flex min-w-0 flex-col gap-0.5">
                        <span className="truncate text-sm font-medium text-foreground">
                            {person.name}
                        </span>
                        <span className="truncate text-xs text-muted-foreground">
                            {isClient ? (
                                <>
                                    {dayLabel(PTO_REQUEST.startOffsetDays)}
                                    <span aria-hidden>{' – '}</span>
                                    {dayLabel(
                                        PTO_REQUEST.startOffsetDays +
                                            PTO_REQUEST.days -
                                            1,
                                    )}
                                    {' · '}
                                </>
                            ) : null}
                            {t('{{count}} days', { count: PTO_REQUEST.days })}
                        </span>
                    </span>
                </span>
                <span aria-live="polite" className="shrink-0">
                    <Badge variant={isApproved ? 'green' : 'amber'}>
                        {isApproved
                            ? t('Approved', { context: 'status' })
                            : t('Pending approval')}
                    </Badge>
                </span>
            </div>
            <p
                aria-hidden={!isApproved}
                className={cn(
                    'mt-3 border-t border-divider pt-3 text-xs text-muted-foreground transition-opacity duration-500 motion-reduce:transition-none',
                    isApproved ? 'opacity-100' : 'opacity-0',
                )}
            >
                {t('Approved by')} {approver.name}
            </p>
        </section>
    );
}
