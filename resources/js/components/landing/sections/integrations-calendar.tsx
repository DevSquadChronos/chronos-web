import { useTranslation } from 'react-i18next';
import {
    CHECKOUT_TASK,
    REFUND_TASK,
    SPRINT_SYNC_MEETING,
    STANDUP_MEETING,
} from '@/components/landing/demo-data';
import LandingCard from '@/components/landing/sections/landing-card';
import { CLOCK_FORMAT, workdayDate } from '@/components/landing/workday/time';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';

/** Half-hour labels down the side, as minutes of the day (09:00 to 10:30). */
const HOUR_MINUTES = [540, 570, 600, 630] as const;

type CalendarEvent = {
    readonly id: string;
    readonly title: string;
    readonly detail?: string;
    /** CSS grid-row in 15-minute rows. */
    readonly row: string;
    readonly tone: 'calendar' | 'task' | 'task-alt' | 'meeting';
};

const CALENDAR_EVENTS: readonly CalendarEvent[] = [
    { id: 'standup', title: STANDUP_MEETING, row: '2', tone: 'calendar' },
    { id: 'sync', title: SPRINT_SYNC_MEETING, row: '7', tone: 'calendar' },
];

const TRACKED_EVENTS: readonly CalendarEvent[] = [
    { id: 'chronos-142-a', title: CHECKOUT_TASK.key, row: '1', tone: 'task' },
    { id: 'standup', title: STANDUP_MEETING, row: '2', tone: 'meeting' },
    {
        id: 'chronos-142-b',
        title: CHECKOUT_TASK.key,
        detail: CHECKOUT_TASK.name,
        row: '3 / span 4',
        tone: 'task',
    },
    { id: 'sync', title: SPRINT_SYNC_MEETING, row: '7', tone: 'meeting' },
    { id: 'chronos-145', title: REFUND_TASK.key, row: '8', tone: 'task-alt' },
];

const EVENT_TONES: Readonly<Record<CalendarEvent['tone'], string>> = {
    calendar:
        'border-l-3 border-(--lp-fill-meet) bg-[color-mix(in_srgb,var(--lp-fill-meet)_14%,transparent)]',
    task: 'bg-(--lp-fill-a) text-(--lp-on-fill-a)',
    'task-alt': 'bg-(--lp-fill-b) text-(--lp-on-fill-b)',
    meeting: 'bg-(--lp-fill-meet) text-(--lp-on-fill-meet)',
};

/** Google Calendar meetings beside the time tracked that morning; a static illustration. */
export default function IntegrationsCalendar() {
    const { t } = useTranslation();
    const format = useFormat();

    return (
        <LandingCard
            as="figure"
            className="col-span-12 min-[1101px]:col-span-7"
        >
            <div className="mb-4 flex flex-col gap-1.5">
                <h3>{t('Google Calendar')}</h3>
                <p className="text-[15px] text-(--lp-ink-2)">
                    {t('Meetings appear beside the time you tracked.')}
                </p>
            </div>
            <div
                role="img"
                aria-label={t(
                    'Illustration of calendar events next to tracked time',
                )}
                className="grid grid-cols-[44px_minmax(0,1fr)_minmax(0,1fr)] gap-x-2 rounded-(--lp-r-md) border border-(--lp-line) bg-(--lp-page) p-3.5 text-[12.5px]"
            >
                <span />
                <span className="pb-2 font-bold text-(--lp-ink-3)">
                    {t('Calendar')}
                </span>
                <span className="pb-2 font-bold text-(--lp-ink-3)">
                    {t('Tracked')}
                </span>
                <div className="lp-mono grid grid-rows-[repeat(4,68px)] text-(--lp-ink-3)">
                    {HOUR_MINUTES.map((minute) => (
                        <span key={minute}>
                            {format.date(workdayDate(minute), CLOCK_FORMAT)}
                        </span>
                    ))}
                </div>
                <CalendarColumn events={CALENDAR_EVENTS} />
                <CalendarColumn events={TRACKED_EVENTS} />
            </div>
            <figcaption className="mt-2.5 text-[13px] text-(--lp-ink-3)">
                {t('Any calendar event can also become a task.')}
            </figcaption>
        </LandingCard>
    );
}

function CalendarColumn({
    events,
}: {
    readonly events: readonly CalendarEvent[];
}) {
    return (
        <div className="lp-int-cal-col">
            {events.map((event) => (
                <div
                    key={event.id}
                    className={cn(
                        'my-px flex min-w-0 flex-col gap-0.5 overflow-hidden rounded-md px-[7px] py-1 leading-[1.25]',
                        EVENT_TONES[event.tone],
                    )}
                    style={{ gridRow: event.row }}
                >
                    <b className="truncate text-[12.5px]">{event.title}</b>
                    {event.detail !== undefined && (
                        <span className="truncate text-[11.5px]">
                            {event.detail}
                        </span>
                    )}
                </div>
            ))}
        </div>
    );
}
