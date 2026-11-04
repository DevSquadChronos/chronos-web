import { useState } from 'react';
import ClientPaginationFooter from '@/components/client-pagination-footer';
import SectionCard, {
    DataTableSkeleton,
} from '@/components/dashboard/section-card';
import ExportCsvLink from '@/components/reports/overview/export-csv-link';
import UserAvatar from '@/components/user-avatar';
import { AVATAR_INITIALS_CLASSES } from '@/lib/dashboard';
import { cn } from '@/lib/utils';
import { exportMethod as reportsExport } from '@/routes/reports';
import type {
    OverviewDay,
    OverviewDayState,
    OverviewPersonDay,
    OverviewReport,
} from '@/types/reports';

type Props = {
    readonly organization: string;
    readonly query: Readonly<Record<string, string | string[]>>;
    readonly overview?: Readonly<OverviewReport>;
    readonly range: string;
};

const SHORT_HEADER_MAX_DAYS = 10;

const ROWS_PER_PAGE = 10;

const LIGHT_EXPECTED_MAX_SECONDS = 25_200;

const LEGEND: readonly { state: OverviewDayState; label: string }[] = [
    { state: 'expected', label: 'Expected day (6–8h)' },
    { state: 'over', label: 'Over 8h' },
    { state: 'short', label: 'Short day (under 6h)' },
    { state: 'missing', label: 'Missing workday (0h)' },
    { state: 'weekend-off', label: 'Weekend, not worked' },
];

const STATE_MEANING: Record<OverviewDayState, string> = {
    expected: 'expected day (6–8h)',
    over: 'over 8h',
    short: 'short day (under 6h)',
    missing: 'missing workday',
    'weekend-off': 'not worked',
};

const STATE_CLASSES: Record<OverviewDayState, string> = {
    expected:
        'bg-[color-mix(in_oklab,var(--color-series-1)_64%,var(--color-card))] text-white dark:bg-[color-mix(in_oklab,var(--color-series-1)_39%,transparent)] dark:text-foreground',
    over: 'bg-series-1 text-white dark:text-background',
    short: 'bg-amber-100 text-amber-800 dark:bg-amber-900/60 dark:text-amber-200',
    missing: 'bg-muted text-muted-foreground',
    'weekend-off': 'bg-transparent text-muted-foreground',
};

const LIGHT_EXPECTED_CLASSES =
    'bg-[color-mix(in_oklab,var(--color-series-1)_57%,var(--color-card))] text-white dark:bg-[color-mix(in_oklab,var(--color-series-1)_34%,transparent)] dark:text-foreground';

function dateOf(day: string): Date {
    return new Date(`${day}T00:00:00Z`);
}

function weekday(day: string): string {
    return dateOf(day).toLocaleDateString('en-US', {
        weekday: 'short',
        timeZone: 'UTC',
    });
}

function hoursLabel(seconds: number): string {
    return `${Number((seconds / 3600).toFixed(1))}h`;
}

function cellText(cell: Readonly<OverviewPersonDay>): string {
    if (cell.state === 'weekend-off') {
        return '–';
    }

    return hoursLabel(cell.seconds);
}

function cellClasses(cell: Readonly<OverviewPersonDay>): string {
    return cell.state === 'expected' &&
        cell.seconds < LIGHT_EXPECTED_MAX_SECONDS
        ? LIGHT_EXPECTED_CLASSES
        : STATE_CLASSES[cell.state];
}

function cellDescription(
    name: string,
    day: Readonly<OverviewDay>,
    cell: Readonly<OverviewPersonDay>,
): string {
    const month = dateOf(day.date).toLocaleDateString('en-US', {
        month: 'short',
        timeZone: 'UTC',
    });
    const date = `${weekday(day.date)} ${dateOf(day.date).getUTCDate()} ${month}`;
    const weekend = day.isWeekend ? ' · weekend' : '';

    return `${name}, ${date}: ${hoursLabel(cell.seconds)} · ${STATE_MEANING[cell.state]}${weekend}`;
}

function Grid({ overview }: { readonly overview: Readonly<OverviewReport> }) {
    const { days, people } = overview;
    const [page, setPage] = useState(1);
    const currentPage = Math.min(
        page,
        Math.max(1, Math.ceil(people.length / ROWS_PER_PAGE)),
    );
    const pageRows = people.slice(
        (currentPage - 1) * ROWS_PER_PAGE,
        currentPage * ROWS_PER_PAGE,
    );
    const isShortPeriod = days.length <= SHORT_HEADER_MAX_DAYS;
    const columns = {
        gridTemplateColumns: `200px repeat(${days.length}, minmax(48px, 1fr))`,
    };

    return (
        <div className="flex flex-col gap-4">
            <div className="overflow-x-auto">
                <div
                    role="table"
                    aria-label="Hours by person and day"
                    className="flex min-w-min flex-col gap-1"
                >
                    <div role="row" className="grid gap-1" style={columns}>
                        <div role="columnheader">
                            <span className="sr-only">Person</span>
                        </div>
                        {days.map((day) => (
                            <div
                                key={day.date}
                                role="columnheader"
                                className={cn(
                                    'pb-1 text-center font-mono text-xs/4 font-medium whitespace-nowrap',
                                    day.isWeekend
                                        ? 'text-muted-foreground/60'
                                        : 'text-muted-foreground',
                                )}
                            >
                                {isShortPeriod
                                    ? `${weekday(day.date)} ${dateOf(day.date).getUTCDate()}`
                                    : dateOf(day.date).getUTCDate()}
                            </div>
                        ))}
                    </div>

                    {pageRows.map((person) => (
                        <div
                            key={person.id}
                            role="row"
                            className="grid items-center gap-1"
                            style={columns}
                        >
                            <div
                                role="rowheader"
                                className="flex min-w-0 items-center gap-2 pr-2"
                            >
                                <UserAvatar
                                    user={{
                                        name: person.name,
                                        avatar: person.avatar,
                                    }}
                                    className="size-7 shrink-0"
                                    fallbackClassName={cn(
                                        AVATAR_INITIALS_CLASSES,
                                        'text-[11px]',
                                    )}
                                />
                                <span className="flex min-w-0 flex-col gap-0.5">
                                    <span className="truncate text-[13px]/[18px] font-medium text-foreground">
                                        {person.name}
                                    </span>
                                    {person.role === null ? null : (
                                        <span className="truncate text-xs/4 font-medium text-muted-foreground">
                                            {person.role}
                                        </span>
                                    )}
                                </span>
                            </div>
                            {days.map((day, index) => {
                                const cell = person.days[index];
                                const description = cellDescription(
                                    person.name,
                                    day,
                                    cell,
                                );

                                return (
                                    <div
                                        key={day.date}
                                        role="cell"
                                        title={description}
                                        aria-label={description}
                                        className={cn(
                                            'flex h-[42px] items-center justify-center rounded-md font-mono text-xs/4 font-medium tabular-nums',
                                            cellClasses(cell),
                                        )}
                                    >
                                        {cellText(cell)}
                                    </div>
                                );
                            })}
                        </div>
                    ))}
                </div>
            </div>

            <ul className="flex flex-wrap items-center gap-x-5 gap-y-2 text-xs/4 font-medium text-muted-foreground">
                {LEGEND.map((item) => (
                    <li key={item.state} className="flex items-center gap-2">
                        <span
                            aria-hidden="true"
                            className={cn(
                                'size-3 rounded-[3px]',
                                STATE_CLASSES[item.state],
                                item.state === 'weekend-off' &&
                                    'border border-border',
                            )}
                        />
                        {item.label}
                    </li>
                ))}
            </ul>

            <div className="-mx-6 -mb-6">
                <ClientPaginationFooter
                    page={currentPage}
                    perPage={ROWS_PER_PAGE}
                    total={people.length}
                    onPageChange={setPage}
                />
            </div>
        </div>
    );
}

export default function HoursHeatmap({
    organization,
    query,
    overview,
    range,
}: Props) {
    return (
        <SectionCard
            title="Hours by person and day"
            subtitle={`Hours tracked per day · ${range}.`}
            slot="overview"
            fallback={<DataTableSkeleton />}
            action={
                <ExportCsvLink
                    href={reportsExport.url(
                        { organization, export: 'hours-by-day' },
                        { query },
                    )}
                />
            }
        >
            {overview === undefined ? null : <Grid overview={overview} />}
        </SectionCard>
    );
}
