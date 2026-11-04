import { ArrowDown, ArrowUp, ChevronsUpDown } from 'lucide-react';
import { useMemo, useState } from 'react';
import ClientPaginationFooter from '@/components/client-pagination-footer';
import SectionCard, {
    DataTableSkeleton,
} from '@/components/dashboard/section-card';
import ExportCsvLink from '@/components/reports/overview/export-csv-link';
import { Badge } from '@/components/ui/badge';
import UserAvatar from '@/components/user-avatar';
import {
    AVATAR_INITIALS_CLASSES,
    formatDashboardDuration,
} from '@/lib/dashboard';
import { cn } from '@/lib/utils';
import { exportMethod as reportsExport } from '@/routes/reports';
import type {
    OverviewPerson,
    OverviewReport,
    ReportFlag,
} from '@/types/reports';

type Props = {
    readonly organization: string;
    readonly query: Readonly<Record<string, string | string[]>>;
    readonly overview?: Readonly<OverviewReport>;
    readonly caption: string;
};

type SortKey = 'person' | 'tracked' | 'idle' | 'activity' | 'manual' | 'flags';

type Sort = {
    key: SortKey;
    direction: 'asc' | 'desc';
};

const COLUMNS: readonly { key: SortKey; label: string }[] = [
    { key: 'person', label: 'Person' },
    { key: 'tracked', label: 'Tracked' },
    { key: 'idle', label: 'Idle' },
    { key: 'activity', label: 'Activity' },
    { key: 'manual', label: 'Manual' },
    { key: 'flags', label: 'Flags' },
];

const FLAG_LABELS: Record<ReportFlag, string> = {
    'below-expected': 'Below expected',
    'above-expected': 'Above expected',
    'low-activity': 'Low activity',
    'high-manual': 'High manual',
};

const FLAG_VARIANTS: Record<ReportFlag, 'amber' | 'cyan' | 'red'> = {
    'below-expected': 'amber',
    'above-expected': 'cyan',
    'low-activity': 'red',
    'high-manual': 'amber',
};

const VISIBLE_FLAGS = 2;

const ROWS_PER_PAGE = 10;

const ROW_CLASSES =
    'grid grid-cols-[minmax(220px,1.6fr)_minmax(96px,1fr)_minmax(72px,0.8fr)_minmax(132px,1fr)_minmax(96px,1fr)_minmax(220px,1.4fr)] items-center gap-x-6 px-4 tabular-nums';

function sortValue(person: Readonly<OverviewPerson>, key: SortKey) {
    switch (key) {
        case 'person':
            return null;
        case 'tracked':
            return person.trackedSeconds;
        case 'idle':
            return person.idlePercent;
        case 'activity':
            return person.activityPercent;
        case 'manual':
            return person.manualSeconds;
        case 'flags':
            return person.flags.length;
    }
}

function sorted(
    people: readonly OverviewPerson[],
    { key, direction }: Readonly<Sort>,
): OverviewPerson[] {
    const sign = direction === 'asc' ? 1 : -1;

    return [...people].sort((a, b) => {
        const byName = a.name.localeCompare(b.name);

        if (key === 'person') {
            return sign * byName;
        }

        const valueA = sortValue(a, key);
        const valueB = sortValue(b, key);

        if (valueA === null || valueB === null) {
            return valueA === valueB ? byName : valueA === null ? 1 : -1;
        }

        return sign * (valueA - valueB) || byName;
    });
}

function ActivityShare({ percent }: { readonly percent: number | null }) {
    if (percent === null) {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <span className="flex items-center gap-2">
            <span
                aria-hidden="true"
                className="h-1.5 w-16 overflow-hidden rounded-full bg-muted"
            >
                <span
                    className="block h-full rounded-full bg-brand"
                    style={{ width: `${Math.min(percent, 100)}%` }}
                />
            </span>
            {percent}%
        </span>
    );
}

function Flags({ flags }: { readonly flags: readonly ReportFlag[] }) {
    const hidden = flags.length - VISIBLE_FLAGS;

    return (
        <span className="flex flex-wrap items-center gap-1">
            {flags.slice(0, VISIBLE_FLAGS).map((flag) => (
                <Badge key={flag} variant={FLAG_VARIANTS[flag]}>
                    {FLAG_LABELS[flag]}
                </Badge>
            ))}
            {hidden > 0 ? (
                <Badge
                    variant="neutral"
                    title={flags
                        .slice(VISIBLE_FLAGS)
                        .map((flag) => FLAG_LABELS[flag])
                        .join(', ')}
                >
                    +{hidden}
                </Badge>
            ) : null}
        </span>
    );
}

function PersonCell({ person }: { readonly person: Readonly<OverviewPerson> }) {
    return (
        <div role="cell" className="flex min-w-0 items-center gap-2">
            <UserAvatar
                user={{ name: person.name, avatar: person.avatar }}
                className="size-7 shrink-0"
                fallbackClassName={cn(AVATAR_INITIALS_CLASSES, 'text-[11px]')}
            />
            <span className="flex min-w-0 flex-col gap-0.5">
                <span className="truncate text-foreground">{person.name}</span>
                {person.role === null ? null : (
                    <span className="truncate text-xs/4 font-medium text-muted-foreground">
                        {person.role}
                    </span>
                )}
            </span>
        </div>
    );
}

function Table({
    overview,
    sort,
    onSort,
    page,
    onPageChange,
}: {
    readonly overview: Readonly<OverviewReport>;
    readonly sort: Readonly<Sort>;
    readonly onSort: (key: SortKey) => void;
    readonly page: number;
    readonly onPageChange: (page: number) => void;
}) {
    const rows = useMemo(
        () => sorted(overview.people, sort),
        [overview.people, sort],
    );
    const { totals } = overview;
    const currentPage = Math.min(
        page,
        Math.max(1, Math.ceil(rows.length / ROWS_PER_PAGE)),
    );
    const pageRows = rows.slice(
        (currentPage - 1) * ROWS_PER_PAGE,
        currentPage * ROWS_PER_PAGE,
    );

    return (
        <>
            <div className="overflow-x-auto">
                <div
                    role="table"
                    aria-label="Activity summary"
                    className="min-w-[960px]"
                >
                    <div role="rowgroup">
                        <div
                            role="row"
                            className={cn(
                                ROW_CLASSES,
                                'h-10 border-b border-border text-xs/4 font-bold tracking-[0.04em] text-muted-foreground uppercase',
                            )}
                        >
                            {COLUMNS.map((column) => {
                                const isActive = column.key === sort.key;
                                const SortIcon = isActive
                                    ? sort.direction === 'asc'
                                        ? ArrowUp
                                        : ArrowDown
                                    : ChevronsUpDown;

                                return (
                                    <div
                                        key={column.key}
                                        role="columnheader"
                                        aria-sort={
                                            isActive
                                                ? sort.direction === 'asc'
                                                    ? 'ascending'
                                                    : 'descending'
                                                : undefined
                                        }
                                        className="flex"
                                    >
                                        <button
                                            type="button"
                                            onClick={() => onSort(column.key)}
                                            className={cn(
                                                '-mx-1 inline-flex items-center gap-1 rounded-[2px] px-1 py-0.5 whitespace-nowrap uppercase transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                                isActive && 'text-foreground',
                                            )}
                                        >
                                            {column.label}
                                            <SortIcon
                                                aria-hidden="true"
                                                className="size-3"
                                            />
                                        </button>
                                    </div>
                                );
                            })}
                        </div>
                    </div>

                    <div role="rowgroup">
                        {pageRows.map((person) => (
                            <div
                                key={person.id}
                                role="row"
                                className={cn(
                                    ROW_CLASSES,
                                    'min-h-[52px] border-b border-divider py-2 text-[13px]/[18px] font-medium text-body',
                                )}
                            >
                                <PersonCell person={person} />
                                <div
                                    role="cell"
                                    className="font-bold text-foreground"
                                >
                                    {formatDashboardDuration(
                                        person.trackedSeconds,
                                    )}
                                </div>
                                <div role="cell">{person.idlePercent}%</div>
                                <div role="cell">
                                    <ActivityShare
                                        percent={person.activityPercent}
                                    />
                                </div>
                                <div role="cell">
                                    {formatDashboardDuration(
                                        person.manualSeconds,
                                    )}
                                </div>
                                <div role="cell">
                                    <Flags flags={person.flags} />
                                </div>
                            </div>
                        ))}
                    </div>

                    <div role="rowgroup">
                        <div
                            role="row"
                            className={cn(
                                ROW_CLASSES,
                                'min-h-11 bg-accent py-2 text-sm/5 font-extrabold text-foreground dark:bg-white/[0.06]',
                            )}
                        >
                            <div role="cell">Total</div>
                            <div role="cell">
                                {formatDashboardDuration(totals.trackedSeconds)}
                            </div>
                            <div role="cell">{totals.idlePercent}%</div>
                            <div role="cell">
                                {totals.activityPercent === null
                                    ? '—'
                                    : `${totals.activityPercent}% avg`}
                            </div>
                            <div role="cell">
                                {formatDashboardDuration(totals.manualSeconds)}
                            </div>
                            <div role="cell">{totals.flaggedCount} flagged</div>
                        </div>
                    </div>
                </div>
            </div>

            <div className="-mx-6 -mb-6">
                <ClientPaginationFooter
                    page={currentPage}
                    perPage={ROWS_PER_PAGE}
                    total={rows.length}
                    onPageChange={onPageChange}
                />
            </div>
        </>
    );
}

export default function ActivitySummaryTable({
    organization,
    query,
    overview,
    caption,
}: Props) {
    const [sort, setSort] = useState<Sort>({
        key: 'tracked',
        direction: 'desc',
    });
    const [page, setPage] = useState(1);

    const onSort = (key: SortKey) => {
        setPage(1);
        setSort((current) =>
            current.key === key
                ? {
                      key,
                      direction: current.direction === 'asc' ? 'desc' : 'asc',
                  }
                : { key, direction: key === 'person' ? 'asc' : 'desc' },
        );
    };

    return (
        <SectionCard
            title="Activity summary"
            subtitle={caption}
            slot="overview"
            fallback={<DataTableSkeleton />}
            action={
                <ExportCsvLink
                    href={reportsExport.url(
                        { organization, export: 'activity-summary' },
                        {
                            query: {
                                ...query,
                                sort: sort.key,
                                direction: sort.direction,
                            },
                        },
                    )}
                />
            }
        >
            {overview === undefined ? null : (
                <Table
                    overview={overview}
                    sort={sort}
                    onSort={onSort}
                    page={page}
                    onPageChange={setPage}
                />
            )}
        </SectionCard>
    );
}
