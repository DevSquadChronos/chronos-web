import { usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ChevronsUpDown, Users } from 'lucide-react';
import type { ReactNode } from 'react';
import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import ClientPaginationFooter from '@/components/client-pagination-footer';
import { DataTableSkeleton } from '@/components/dashboard/section-card';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import UserAvatar from '@/components/user-avatar';
import {
    AVATAR_INITIALS_CLASSES,
    TABLE_HEAD_BAND_CLASSES,
    UNAVAILABLE_METRICS,
    formatPercent,
} from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';
import type {
    TeamDashboardComparePeople,
    TeamDashboardPersonRow,
} from '@/types/dashboard';

type PageProps = {
    comparePeople: TeamDashboardComparePeople;
};

type SortKey =
    | 'name'
    | 'tracked'
    | 'productive'
    | 'idle'
    | 'meetings'
    | 'manual'
    | 'unproductive'
    | 'daysAbsent';

const ROWS_PER_PAGE = 10;

const COLUMNS: readonly { key: SortKey; labelKey: string }[] = [
    { key: 'name', labelKey: 'common.name' },
    { key: 'tracked', labelKey: 'dashboard.compare.tracked' },
    { key: 'productive', labelKey: 'dashboard.compare.productive' },
    { key: 'idle', labelKey: 'dashboard.compare.idle' },
    { key: 'meetings', labelKey: 'dashboard.compare.meetings' },
    { key: 'manual', labelKey: 'dashboard.compare.manualMobile' },
    { key: 'unproductive', labelKey: 'dashboard.compare.unproductive' },
    { key: 'daysAbsent', labelKey: 'dashboard.compare.daysAbsentColumn' },
];

const FRAME_CLASSES =
    'overflow-hidden rounded-2xl border border-border bg-card';

const ROW_CLASSES =
    'grid min-w-min grid-cols-[minmax(200px,1.4fr)_minmax(96px,1fr)_minmax(104px,1fr)_minmax(120px,1fr)_minmax(96px,1fr)_minmax(132px,1fr)_minmax(116px,1fr)_minmax(108px,1fr)] items-center gap-x-6 px-6 tabular-nums';

type SortDirection = 'ascending' | 'descending';

type Sort = {
    key: SortKey;
    direction: SortDirection;
};

type Totals = Pick<
    TeamDashboardPersonRow,
    | 'trackedSeconds'
    | 'manualSeconds'
    | 'idleSeconds'
    | 'meetingSeconds'
    | 'daysAbsent'
>;

function defaultDirection(key: SortKey): SortDirection {
    return key === 'name' ? 'ascending' : 'descending';
}

function share(
    part: number,
    row: Readonly<TeamDashboardPersonRow>,
): number | null {
    return row.trackedSeconds > 0 ? part / row.trackedSeconds : null;
}

function rankValue(
    row: Readonly<TeamDashboardPersonRow>,
    key: Exclude<SortKey, 'name'>,
): number | null {
    switch (key) {
        case 'tracked':
            return row.trackedSeconds;
        case 'productive':
            return share(UNAVAILABLE_METRICS.productiveSeconds, row);
        case 'idle':
            return share(row.idleSeconds, row);
        case 'meetings':
            return share(row.meetingSeconds, row);
        case 'manual':
            return share(
                row.manualSeconds + UNAVAILABLE_METRICS.mobileSeconds,
                row,
            );
        case 'unproductive':
            return row.trackedSeconds > 0
                ? UNAVAILABLE_METRICS.unproductiveSeconds
                : null;
        case 'daysAbsent':
            return row.daysAbsent;
    }
}

function ranked(
    rows: readonly TeamDashboardPersonRow[],
    { key, direction }: Readonly<Sort>,
): TeamDashboardPersonRow[] {
    const sign = direction === 'ascending' ? 1 : -1;

    return [...rows].sort((a, b) => {
        const byName = a.name.localeCompare(b.name);

        if (key === 'name') {
            return sign * byName;
        }

        const valueA = rankValue(a, key);
        const valueB = rankValue(b, key);

        if (valueA === null || valueB === null) {
            return valueA === valueB ? byName : valueA === null ? 1 : -1;
        }

        return sign * (valueA - valueB) || byName;
    });
}

function sumOf(rows: readonly TeamDashboardPersonRow[]): Totals {
    return rows.reduce<Totals>(
        (totals, row) => ({
            trackedSeconds: totals.trackedSeconds + row.trackedSeconds,
            manualSeconds: totals.manualSeconds + row.manualSeconds,
            idleSeconds: totals.idleSeconds + row.idleSeconds,
            meetingSeconds: totals.meetingSeconds + row.meetingSeconds,
            daysAbsent: totals.daysAbsent + row.daysAbsent,
        }),
        {
            trackedSeconds: 0,
            manualSeconds: 0,
            idleSeconds: 0,
            meetingSeconds: 0,
            daysAbsent: 0,
        },
    );
}

function percentOrDash(part: number, trackedSeconds: number): string {
    return trackedSeconds > 0 ? formatPercent(part, trackedSeconds) : '–';
}

function MetricCells({
    values,
    isTotal = false,
}: {
    readonly values: Readonly<Totals>;
    readonly isTotal?: boolean;
}) {
    const { t } = useTranslation();
    const { duration } = useFormat();
    const { trackedSeconds, idleSeconds, daysAbsent } = values;

    return (
        <>
            <div
                role="cell"
                className={cn(
                    'text-right',
                    !isTotal && 'font-bold text-foreground',
                )}
            >
                {duration(trackedSeconds)}
            </div>
            <div role="cell" className="text-right">
                {percentOrDash(
                    UNAVAILABLE_METRICS.productiveSeconds,
                    trackedSeconds,
                )}
            </div>
            <div role="cell" className="text-right whitespace-nowrap">
                {trackedSeconds > 0
                    ? `${formatPercent(idleSeconds, trackedSeconds)} · ${duration(idleSeconds)}`
                    : '–'}
            </div>
            <div role="cell" className="text-right">
                {percentOrDash(values.meetingSeconds, trackedSeconds)}
            </div>
            <div role="cell" className="text-right">
                {percentOrDash(
                    values.manualSeconds + UNAVAILABLE_METRICS.mobileSeconds,
                    trackedSeconds,
                )}
            </div>
            <div role="cell" className="text-right">
                {trackedSeconds > 0
                    ? duration(UNAVAILABLE_METRICS.unproductiveSeconds)
                    : '–'}
            </div>
            <div role="cell" className="text-right">
                {!isTotal && daysAbsent > 0 ? (
                    <span className="inline-flex h-5 items-center rounded-full bg-danger-50 px-1.5 text-xs/4 font-bold tracking-[0.08em] whitespace-nowrap text-danger-700 uppercase dark:bg-danger-950 dark:text-danger-300">
                        {t('dashboard.compare.daysAbsent', {
                            count: daysAbsent,
                        })}
                    </span>
                ) : (
                    daysAbsent
                )}
            </div>
        </>
    );
}

function PersonCell({
    row,
}: {
    readonly row: Readonly<TeamDashboardPersonRow>;
}) {
    const { t } = useTranslation();

    return (
        <div role="cell" className="flex min-w-0 items-center gap-2">
            <span className="relative flex shrink-0">
                <UserAvatar
                    user={{ name: row.name, avatar: row.avatar }}
                    className="size-7"
                    fallbackClassName={cn(
                        AVATAR_INITIALS_CLASSES,
                        'text-[11px]',
                    )}
                />
                <span
                    aria-hidden="true"
                    className={cn(
                        'absolute -right-px -bottom-px size-2 rounded-full ring-2 ring-card',
                        row.isWorkingNow ? 'bg-success' : 'bg-muted-foreground',
                    )}
                />
            </span>
            <span className="flex min-w-0 flex-col gap-0.5">
                <span className="truncate text-foreground">{row.name}</span>
                <span className="truncate text-xs/4 font-medium text-muted-foreground">
                    {row.isWorkingNow
                        ? t('dashboard.compare.working')
                        : t('dashboard.compare.offline')}
                </span>
            </span>
        </div>
    );
}

function ComparePeopleHeading({ children }: { readonly children?: ReactNode }) {
    const { t } = useTranslation();

    return (
        <div className="flex flex-wrap items-end justify-between gap-4">
            <div className="flex flex-col gap-0.5">
                <h2 className="text-base/6 font-bold text-foreground">
                    {t('dashboard.compare.title')}
                </h2>
                <p className="text-[13px]/[18px] font-medium text-muted-foreground">
                    {t('dashboard.compare.description')}
                </p>
            </div>
            {children}
        </div>
    );
}

function LiveBadge({
    workingNow,
    total,
}: {
    readonly workingNow: number;
    readonly total: number;
}) {
    const { t } = useTranslation();
    const { number } = useFormat();

    return (
        <span className="inline-flex h-5 items-center gap-1.5 rounded-full bg-success/10 px-1.5 text-xs/4 font-bold tracking-[0.08em] whitespace-nowrap text-success uppercase tabular-nums dark:bg-success/14">
            <span aria-hidden="true" className="relative flex size-1.5">
                <span className="absolute inset-0 animate-ping rounded-full bg-current opacity-75 motion-reduce:animate-none" />
                <span className="relative size-1.5 rounded-full bg-current" />
            </span>
            {t('dashboard.compare.liveNow', {
                working: number(workingNow),
                total: number(total),
            })}
        </span>
    );
}

export function ComparePeopleSkeleton() {
    return (
        <section className="flex flex-col gap-3">
            <ComparePeopleHeading />
            <div className={FRAME_CLASSES}>
                <DataTableSkeleton />
            </div>
        </section>
    );
}

export default function ComparePeopleSection() {
    const { t } = useTranslation();
    const { comparePeople } = usePage<PageProps>().props;
    const [sort, setSort] = useState<Sort>({
        key: 'tracked',
        direction: 'descending',
    });
    const [page, setPage] = useState(1);

    const rows = useMemo(
        () => ranked(comparePeople.rows, sort),
        [comparePeople.rows, sort],
    );
    const totals = useMemo(
        () => sumOf(comparePeople.rows),
        [comparePeople.rows],
    );

    const currentPage = Math.min(
        page,
        Math.max(1, Math.ceil(rows.length / ROWS_PER_PAGE)),
    );
    const pageRows = rows.slice(
        (currentPage - 1) * ROWS_PER_PAGE,
        currentPage * ROWS_PER_PAGE,
    );

    const workingNow = rows.filter((row) => row.isWorkingNow).length;
    const hasRows = rows.length > 0 && totals.trackedSeconds > 0;

    const rankBy = (key: SortKey) => {
        setSort((current) =>
            current.key === key
                ? {
                      key,
                      direction:
                          current.direction === 'ascending'
                              ? 'descending'
                              : 'ascending',
                  }
                : { key, direction: defaultDirection(key) },
        );
        setPage(1);
    };

    return (
        <section className="flex flex-col gap-3">
            <ComparePeopleHeading>
                {rows.length === 0 ? null : (
                    <LiveBadge workingNow={workingNow} total={rows.length} />
                )}
            </ComparePeopleHeading>

            <div className={FRAME_CLASSES}>
                <div className="overflow-x-auto">
                    <div
                        role="table"
                        aria-label={t('dashboard.compare.title')}
                        className="min-w-[1080px]"
                    >
                        <div role="rowgroup">
                            <div
                                role="row"
                                className={cn(
                                    ROW_CLASSES,
                                    TABLE_HEAD_BAND_CLASSES,
                                    'h-11 text-xs/4 font-bold tracking-[0.04em] uppercase',
                                )}
                            >
                                {COLUMNS.map((column) => {
                                    const isActive = column.key === sort.key;
                                    const SortIcon = isActive
                                        ? sort.direction === 'ascending'
                                            ? ArrowUp
                                            : ArrowDown
                                        : ChevronsUpDown;

                                    return (
                                        <div
                                            key={column.key}
                                            role="columnheader"
                                            aria-sort={
                                                isActive
                                                    ? sort.direction
                                                    : undefined
                                            }
                                            className={cn(
                                                'flex',
                                                column.key !== 'name' &&
                                                    'justify-end',
                                            )}
                                        >
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    rankBy(column.key)
                                                }
                                                className={cn(
                                                    '-mx-1 inline-flex items-center gap-1 rounded-[2px] px-1 py-0.5 whitespace-nowrap uppercase transition-colors hover:text-white focus-visible:ring-2 focus-visible:ring-electric focus-visible:outline-none dark:hover:text-white',
                                                    isActive
                                                        ? 'text-white'
                                                        : 'text-[#e7e3f0] dark:text-[#f2f0f7]',
                                                )}
                                            >
                                                {t(column.labelKey)}
                                                <SortIcon
                                                    aria-hidden="true"
                                                    className={cn(
                                                        'size-3',
                                                        !isActive &&
                                                            'text-[#9ea4ba] dark:text-thistle',
                                                    )}
                                                />
                                            </button>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>

                        {hasRows ? (
                            <>
                                <div role="rowgroup">
                                    {pageRows.map((row) => (
                                        <div
                                            key={row.userId}
                                            role="row"
                                            className={cn(
                                                ROW_CLASSES,
                                                'min-h-[52px] py-2 text-[13px]/[18px] font-medium text-body transition-colors not-last:border-b not-last:border-divider even:bg-muted/45 hover:bg-muted dark:even:bg-white/[0.025] dark:hover:bg-thistle/8',
                                            )}
                                        >
                                            <PersonCell row={row} />
                                            <MetricCells values={row} />
                                        </div>
                                    ))}
                                </div>
                                <div role="rowgroup">
                                    <div
                                        role="row"
                                        className={cn(
                                            ROW_CLASSES,
                                            'min-h-11 border-t border-input bg-accent py-2 text-sm/5 font-extrabold text-foreground dark:bg-white/[0.06]',
                                        )}
                                    >
                                        <div role="cell" className="truncate">
                                            {t('dashboard.compare.total', {
                                                count: rows.length,
                                            })}
                                        </div>
                                        <MetricCells values={totals} isTotal />
                                    </div>
                                </div>
                            </>
                        ) : null}
                    </div>
                </div>

                {rows.length === 0 ? (
                    <SectionEmptyState
                        icon={Users}
                        tone="no-results"
                        framed={false}
                        title={t('dashboard.compare.noMatchTitle')}
                        body={t('dashboard.compare.noMatchBody')}
                    />
                ) : null}

                {rows.length > 0 && !hasRows ? (
                    <SectionEmptyState
                        icon={Users}
                        framed={false}
                        title={t('dashboard.compare.noTrackedTitle')}
                        body={t('dashboard.compare.noTrackedBody')}
                    />
                ) : null}

                {hasRows ? (
                    <ClientPaginationFooter
                        page={currentPage}
                        perPage={ROWS_PER_PAGE}
                        total={rows.length}
                        onPageChange={setPage}
                    />
                ) : null}
            </div>
        </section>
    );
}
