import { usePage, usePoll } from '@inertiajs/react';
import { Info } from 'lucide-react';
import type { ReactNode } from 'react';
import { TimelineLegend } from '@/components/dashboard/user/timeline-bar';
import type { Kind } from '@/components/dashboard/user/timeline-bar';
import DashboardWidget from '@/components/dashboard-widget';
import { Card } from '@/components/ui/card';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import type { TodayRow as TodayRowData } from '@/types/reports';
import TodayRow from './today-row';
import TodaySkeleton from './today-skeleton';

const POLL_INTERVAL_MS = 30_000;
const EXPECTED_END_NOTE =
    'Expected end assumes an 8h day plus the breaks taken so far.';

const TODAY_LEGEND_KINDS: readonly Kind[] = ['worked', 'adjusted', 'pto'];

type Props = {
    readonly timezone: string;
};

type PageProps = {
    today: TodayRowData[];
};

function nowLabel(timezone: string): string {
    const now = new Date();
    const date = new Intl.DateTimeFormat('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        timeZone: timezone,
    })
        .formatToParts(now)
        .filter((part) => part.type !== 'literal')
        .map((part) => part.value)
        .join(' ');
    const time = new Intl.DateTimeFormat('en-GB', {
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
        timeZone: timezone,
    }).format(now);

    return `${date} · ${time}`;
}

function TodayCard({ children }: { readonly children: ReactNode }) {
    return <Card className="gap-0 px-6 py-2">{children}</Card>;
}

function TodayList() {
    const { today } = usePage<PageProps>().props;

    if (today.length === 0) {
        return (
            <TodayCard>
                <p className="py-10 text-center text-sm text-muted-foreground">
                    Nobody to show. Change the team, person or project.
                </p>
            </TodayCard>
        );
    }

    return (
        <TodayCard>
            <ul className="flex flex-col">
                {today.map((row) => (
                    <TodayRow key={row.userId} row={row} />
                ))}
            </ul>
        </TodayCard>
    );
}

export default function TodayTab({ timezone }: Props) {
    usePoll(POLL_INTERVAL_MS, { only: ['today'] });

    return (
        <section className="flex flex-col gap-3">
            <div className="flex flex-col gap-0.5">
                <h2 className="text-xl/6 font-extrabold tracking-tight text-foreground">
                    Today's timeline
                </h2>
                <p className="flex items-center gap-1.5 text-sm/5 font-medium text-muted-foreground">
                    <span>
                        {nowLabel(timezone)}.
                        <span className="max-sm:hidden">
                            {' '}
                            {EXPECTED_END_NOTE}
                        </span>
                    </span>
                    <Popover>
                        <PopoverTrigger
                            aria-label="How the expected end is calculated"
                            className="inline-flex size-6 shrink-0 items-center justify-center rounded-full text-muted-foreground hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none sm:hidden"
                        >
                            <Info aria-hidden="true" className="size-4" />
                        </PopoverTrigger>
                        <PopoverContent align="start" className="text-sm">
                            {EXPECTED_END_NOTE}
                        </PopoverContent>
                    </Popover>
                </p>
            </div>

            <TimelineLegend kinds={TODAY_LEGEND_KINDS} />

            <DashboardWidget
                slot="today"
                fallback={
                    <TodayCard>
                        <TodaySkeleton />
                    </TodayCard>
                }
            >
                <TodayList />
            </DashboardWidget>
        </section>
    );
}
