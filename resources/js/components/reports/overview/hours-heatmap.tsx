import { useState } from 'react';
import type { CSSProperties } from 'react';
import { useTranslation } from 'react-i18next';
import ClientPaginationFooter from '@/components/client-pagination-footer';
import { DataTableSkeleton } from '@/components/dashboard/section-card';
import DashboardWidget from '@/components/dashboard-widget';
import ExportCsvButton from '@/components/export-csv-button';
import OverviewSection from '@/components/reports/overview/overview-section';
import UserAvatar from '@/components/user-avatar';
import {
    AVATAR_INITIALS_CLASSES,
    STATUS_TONE_CLASSES,
    formatHoursShort,
} from '@/lib/dashboard';
import { formatDate, formatNumber, useFormat } from '@/lib/format';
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

const WORKDAY_SECONDS = 28_800;

const SHORT_DAY_SECONDS = 21_600;

const DISABLED_TEXT_CLASSES = 'text-[#c9bedb] dark:text-foreground/40';

const PTO_HATCH_SWATCH_CLASSES =
    'bg-[repeating-linear-gradient(135deg,color-mix(in_oklab,var(--color-timeline-pto)_45%,transparent)_0_3px,var(--color-card)_3px_6px)]';

const IN_PROGRESS_CLASSES =
    'border border-dashed border-muted-foreground/40 bg-transparent';

const LEGEND: readonly { labelKey: string; swatch: string }[] = [
    {
        labelKey: 'Expected day (6–8h)',
        swatch: 'bg-[color-mix(in_oklab,var(--color-series-1)_55%,var(--color-card))] dark:bg-[color-mix(in_oklab,var(--color-series-1)_32%,transparent)]',
    },
    { labelKey: 'Over 8h', swatch: 'bg-series-1' },
    {
        labelKey: 'Short day (under 6h)',
        swatch: STATUS_TONE_CLASSES.warning,
    },
    { labelKey: 'Missing workday (0h)', swatch: 'bg-muted' },
    {
        labelKey: 'PTO (paid time off)',
        swatch: PTO_HATCH_SWATCH_CLASSES,
    },
    { labelKey: 'Weekend, not worked', swatch: 'bg-card' },
    {
        labelKey: 'Today, in progress',
        swatch: IN_PROGRESS_CLASSES,
    },
];

const STATE_MEANING_KEYS: Record<OverviewDayState, string> = {
    expected: 'expected day (6–8h)',
    over: 'over 8h',
    short: 'short day (under 6h)',
    missing: 'missing workday',
    'weekend-off': 'not worked',
    pto: 'paid time off',
    'in-progress': 'today, still in progress',
};

type WorkedTone = Extract<OverviewDayState, 'expected' | 'over' | 'short'>;

const STATE_CLASSES: Record<OverviewDayState, string> = {
    expected:
        'bg-[color-mix(in_oklab,var(--color-series-1)_var(--heat-light),var(--color-card))] text-white dark:bg-[color-mix(in_oklab,var(--color-series-1)_var(--heat-dark),transparent)] dark:text-foreground',
    over: 'bg-series-1 text-white dark:text-oxford',
    short: STATUS_TONE_CLASSES.warning,
    missing: 'bg-muted text-muted-foreground',
    'weekend-off': cn('bg-transparent', DISABLED_TEXT_CLASSES),
    pto: 'bg-[repeating-linear-gradient(135deg,color-mix(in_oklab,var(--color-timeline-pto)_35%,transparent)_0_6px,var(--color-card)_6px_12px)] text-foreground',
    'in-progress': cn(IN_PROGRESS_CLASSES, 'text-muted-foreground'),
};

const WORKED_BORDER_CLASSES: Record<WorkedTone, string> = {
    expected:
        'border-2 border-[color-mix(in_oklab,var(--color-series-1)_var(--heat-light),var(--color-card))] dark:border-[color-mix(in_oklab,var(--color-series-1)_var(--heat-dark),transparent)]',
    over: 'border-2 border-series-1',
    short: 'border-2 border-[#fbf1dc] dark:border-warning/14',
};

function workedTone(cell: Readonly<OverviewPersonDay>): WorkedTone | null {
    if (cell.state !== 'pto' || cell.seconds === 0) {
        return null;
    }

    if (cell.seconds < SHORT_DAY_SECONDS) {
        return 'short';
    }

    return cell.seconds <= WORKDAY_SECONDS ? 'expected' : 'over';
}

function dateOf(day: string): Date {
    return new Date(`${day}T00:00:00Z`);
}

function hoursLabel(seconds: number, locale: string): string {
    return formatHoursShort(Math.round(seconds / 360) / 10, locale);
}

function workedHours(seconds: number, locale: string): string {
    return formatNumber(seconds / 3600, locale, {
        minimumFractionDigits: 1,
        maximumFractionDigits: 1,
    });
}

function cellStyle(
    cell: Readonly<OverviewPersonDay>,
): CSSProperties | undefined {
    if (cell.state !== 'expected' && workedTone(cell) !== 'expected') {
        return undefined;
    }

    const share = cell.seconds / WORKDAY_SECONDS;

    return {
        '--heat-light': `${Math.round(30 + share * 35)}%`,
        '--heat-dark': `${Math.round(18 + share * 22)}%`,
    } as CSSProperties;
}

function Grid({ overview }: { readonly overview: Readonly<OverviewReport> }) {
    const { t } = useTranslation();
    const { locale } = useFormat();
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

    const weekdayAndDay = (day: string): string =>
        `${formatDate(dateOf(day), { weekday: 'short', timeZone: 'UTC' }, locale)} ${dateOf(day).getUTCDate()}`;

    const cellText = (cell: Readonly<OverviewPersonDay>): string => {
        if (cell.state === 'weekend-off') {
            return '–';
        }

        return hoursLabel(cell.seconds, locale);
    };

    const cellDescription = (
        name: string,
        day: Readonly<OverviewDay>,
        cell: Readonly<OverviewPersonDay>,
    ): string => {
        const date = formatDate(
            dateOf(day.date),
            {
                weekday: 'short',
                day: 'numeric',
                month: 'short',
                timeZone: 'UTC',
            },
            locale,
        );
        const weekend = day.isWeekend ? t(' · weekend') : '';

        if (cell.state === 'pto') {
            const tracked =
                cell.seconds > 0
                    ? t(' · {{hours}} tracked', {
                          hours: hoursLabel(cell.seconds, locale),
                      })
                    : '';

            return t(
                '{{name}}, {{date}}: {{pto}} · {{hours}} paid{{tracked}}{{weekend}}',
                {
                    name,
                    date,
                    pto: t('PTO', { context: 'short' }),
                    hours: hoursLabel(cell.ptoSeconds, locale),
                    tracked,
                    weekend,
                },
            );
        }

        return t('{{name}}, {{date}}: {{hours}} · {{meaning}}{{weekend}}', {
            name,
            date,
            hours: hoursLabel(cell.seconds, locale),
            meaning: t(STATE_MEANING_KEYS[cell.state]),
            weekend,
        });
    };

    return (
        <div className="flex flex-col gap-4">
            <div className="overflow-x-auto">
                <div
                    role="table"
                    aria-label={t('Hours by person and day')}
                    className="flex min-w-min flex-col gap-1"
                >
                    <div role="row" className="grid gap-1" style={columns}>
                        <div role="columnheader">
                            <span className="sr-only">{t('Person')}</span>
                        </div>
                        {days.map((day) => (
                            <div
                                key={day.date}
                                role="columnheader"
                                className={cn(
                                    'pb-1 text-center font-mono text-xs/4 font-medium whitespace-nowrap',
                                    day.isWeekend
                                        ? DISABLED_TEXT_CLASSES
                                        : 'text-muted-foreground',
                                )}
                            >
                                {isShortPeriod
                                    ? weekdayAndDay(day.date)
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
                                    className="size-7 shrink-0 rounded-[9px]"
                                    fallbackClassName={cn(
                                        AVATAR_INITIALS_CLASSES,
                                        'rounded-[9px] text-[11px]',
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

                                const tone = workedTone(cell);

                                return (
                                    <div
                                        key={day.date}
                                        role="cell"
                                        title={description}
                                        aria-label={description}
                                        style={cellStyle(cell)}
                                        className={cn(
                                            'flex h-[42px] items-center justify-center rounded-lg font-mono text-xs/4 font-medium tabular-nums',
                                            STATE_CLASSES[cell.state],
                                            tone === null
                                                ? null
                                                : WORKED_BORDER_CLASSES[tone],
                                        )}
                                    >
                                        {cell.state === 'pto' ? (
                                            <span className="flex flex-col items-center text-center leading-tight">
                                                <span>
                                                    {`${t('PTO', { context: 'short' })} (${hoursLabel(cell.ptoSeconds, locale)})`}
                                                </span>
                                                {cell.seconds > 0 ? (
                                                    <span className="text-foreground">
                                                        {`+ ${workedHours(cell.seconds, locale)}`}
                                                    </span>
                                                ) : null}
                                            </span>
                                        ) : (
                                            cellText(cell)
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    ))}
                </div>
            </div>

            <ul className="flex flex-wrap items-center gap-4 text-[13px]/[18px] font-medium text-muted-foreground">
                {LEGEND.map((item) => (
                    <li
                        key={item.labelKey}
                        className="flex items-center gap-1.5"
                    >
                        <span
                            aria-hidden="true"
                            className={cn(
                                'h-3 w-4 rounded-[3px] shadow-[inset_0_0_0_1px_var(--color-divider)]',
                                item.swatch,
                            )}
                        />
                        {t(item.labelKey)}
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
    const { t } = useTranslation();

    return (
        <OverviewSection
            title={t('Hours by person and day')}
            subtitle={t(
                'Hours tracked per day · {{range}}. PTO is hatched and its paid hours count toward expected hours.',
                { range },
            )}
            action={
                <ExportCsvButton
                    variant="button"
                    href={reportsExport.url(
                        { organization, export: 'hours-by-day' },
                        { query },
                    )}
                />
            }
        >
            <div className="flex flex-col rounded-2xl border border-border bg-card p-6">
                <DashboardWidget
                    slot="overview"
                    fallback={<DataTableSkeleton />}
                >
                    {overview === undefined ? null : (
                        <Grid overview={overview} />
                    )}
                </DashboardWidget>
            </div>
        </OverviewSection>
    );
}
