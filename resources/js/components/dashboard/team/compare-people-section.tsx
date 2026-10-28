import { usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Users } from 'lucide-react';
import { useMemo, useState } from 'react';
import ClientPaginationFooter from '@/components/client-pagination-footer';
import { METRIC_FILL_COLORS } from '@/components/dashboard/metric-bar';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import UserAvatar from '@/components/user-avatar';
import {
    UNAVAILABLE_METRICS,
    formatDashboardDuration,
    formatPercent,
} from '@/lib/dashboard';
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

const COLUMNS: readonly { key: SortKey; label: string }[] = [
    { key: 'name', label: 'Name' },
    { key: 'tracked', label: 'Tracked' },
    { key: 'productive', label: 'Productive' },
    { key: 'idle', label: 'Idle' },
    { key: 'meetings', label: 'Meetings' },
    { key: 'manual', label: 'Manual & mobile' },
    { key: 'unproductive', label: 'Unproductive' },
    { key: 'daysAbsent', label: 'Days absent' },
];

type SortDirection = 'ascending' | 'descending';

type Sort = {
    key: SortKey;
    direction: SortDirection;
};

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
            return share(UNAVAILABLE_METRICS.meetingSeconds, row);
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

function PercentCell({
    part,
    row,
}: {
    readonly part: number;
    readonly row: Readonly<TeamDashboardPersonRow>;
}) {
    return (
        <TableCell className="text-right font-semibold tabular-nums">
            {row.trackedSeconds > 0
                ? formatPercent(part, row.trackedSeconds)
                : '–'}
        </TableCell>
    );
}

export default function ComparePeopleSection() {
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

    const currentPage = Math.min(
        page,
        Math.max(1, Math.ceil(rows.length / ROWS_PER_PAGE)),
    );
    const pageRows = rows.slice(
        (currentPage - 1) * ROWS_PER_PAGE,
        currentPage * ROWS_PER_PAGE,
    );

    const maxTracked = Math.max(1, ...rows.map((row) => row.trackedSeconds));
    const workingNow = rows.filter((row) => row.isWorkingNow).length;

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
        <section className="flex flex-col gap-4">
            <div className="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-2">
                <div className="flex flex-col gap-0.5">
                    <h2 className="text-base font-semibold">Compare people</h2>
                    <p className="text-xs text-muted-foreground">
                        Select a column to rank by it. Percentages are of each
                        person's tracked time.
                    </p>
                </div>
                <p className="flex items-center gap-2 text-xs text-slate-600 tabular-nums dark:text-slate-400">
                    <span
                        aria-hidden="true"
                        className="size-2 rounded-full bg-green-500 dark:bg-green-400"
                    />
                    {workingNow} of {rows.length} working now
                </p>
            </div>

            {rows.length === 0 ? (
                <SectionEmptyState
                    icon={Users}
                    title="No one selected"
                    body="Pick people from the dropdown above to compare them"
                />
            ) : (
                <Table
                    footer={
                        <ClientPaginationFooter
                            page={currentPage}
                            perPage={ROWS_PER_PAGE}
                            total={rows.length}
                            onPageChange={setPage}
                        />
                    }
                >
                    <TableHeader>
                        <TableRow>
                            {COLUMNS.map((column) => {
                                const isActive = column.key === sort.key;
                                const SortIcon =
                                    sort.direction === 'ascending'
                                        ? ArrowUp
                                        : ArrowDown;

                                return (
                                    <TableHead
                                        key={column.key}
                                        aria-sort={
                                            isActive ? sort.direction : 'none'
                                        }
                                        className={cn(
                                            column.key !== 'name' &&
                                                'text-right',
                                        )}
                                    >
                                        <button
                                            type="button"
                                            onClick={() => rankBy(column.key)}
                                            className={cn(
                                                'inline-flex items-center gap-1 rounded-sm hover:text-foreground focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none dark:focus-visible:ring-indigo-400',
                                                isActive &&
                                                    'text-indigo-700 dark:text-indigo-300',
                                            )}
                                        >
                                            {column.label}
                                            {isActive ? (
                                                <SortIcon
                                                    aria-hidden="true"
                                                    className="size-3.5"
                                                />
                                            ) : null}
                                        </button>
                                    </TableHead>
                                );
                            })}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {pageRows.map((row) => (
                            <TableRow key={row.userId} className="[&>td]:py-3!">
                                <TableCell>
                                    <div className="flex w-40 items-center gap-3">
                                        <span className="relative flex">
                                            <UserAvatar
                                                user={{
                                                    name: row.name,
                                                    avatar: row.avatar,
                                                }}
                                            />
                                            <span
                                                aria-hidden="true"
                                                className={cn(
                                                    'absolute -right-0.5 -bottom-0.5 size-2.5 rounded-full ring-2 ring-white dark:ring-slate-800',
                                                    row.isWorkingNow
                                                        ? 'bg-green-500 dark:bg-green-400'
                                                        : 'bg-slate-300 dark:bg-slate-600',
                                                )}
                                            />
                                        </span>
                                        <span className="truncate font-medium text-foreground">
                                            {row.name}
                                        </span>
                                        <span className="sr-only">
                                            {row.isWorkingNow
                                                ? 'Working'
                                                : 'Offline'}
                                        </span>
                                    </div>
                                </TableCell>
                                <TableCell>
                                    <div className="grid min-w-32 grid-cols-[minmax(0,1fr)_56px] items-center gap-3">
                                        <div
                                            aria-hidden="true"
                                            className="h-1.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700"
                                        >
                                            <div
                                                className={cn(
                                                    'h-full rounded-full',
                                                    METRIC_FILL_COLORS.series,
                                                )}
                                                style={{
                                                    width: `${(row.trackedSeconds / maxTracked) * 100}%`,
                                                }}
                                            />
                                        </div>
                                        <span className="text-right font-semibold tabular-nums">
                                            {formatDashboardDuration(
                                                row.trackedSeconds,
                                            )}
                                        </span>
                                    </div>
                                </TableCell>
                                <PercentCell
                                    part={UNAVAILABLE_METRICS.productiveSeconds}
                                    row={row}
                                />
                                <TableCell className="text-right tabular-nums">
                                    {row.trackedSeconds > 0 ? (
                                        <div className="flex flex-col items-end">
                                            <span className="font-semibold">
                                                {formatPercent(
                                                    row.idleSeconds,
                                                    row.trackedSeconds,
                                                )}
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                {formatDashboardDuration(
                                                    row.idleSeconds,
                                                )}
                                            </span>
                                        </div>
                                    ) : (
                                        <span className="font-semibold">–</span>
                                    )}
                                </TableCell>
                                <PercentCell
                                    part={UNAVAILABLE_METRICS.meetingSeconds}
                                    row={row}
                                />
                                <PercentCell
                                    part={
                                        row.manualSeconds +
                                        UNAVAILABLE_METRICS.mobileSeconds
                                    }
                                    row={row}
                                />
                                <TableCell className="text-right font-semibold tabular-nums">
                                    {row.trackedSeconds > 0
                                        ? formatDashboardDuration(
                                              UNAVAILABLE_METRICS.unproductiveSeconds,
                                          )
                                        : '–'}
                                </TableCell>
                                <TableCell
                                    className={cn(
                                        'text-right font-semibold tabular-nums',
                                        row.daysAbsent > 0
                                            ? 'text-danger-600 dark:text-danger-400'
                                            : 'text-muted-foreground',
                                    )}
                                >
                                    {row.daysAbsent}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            )}
        </section>
    );
}
