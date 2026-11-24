import { ArrowDown, ArrowUp, ChevronsUpDown } from 'lucide-react';
import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import ClientPaginationFooter from '@/components/client-pagination-footer';
import { DataTableSkeleton } from '@/components/dashboard/section-card';
import DashboardWidget from '@/components/dashboard-widget';
import ExportCsvLink from '@/components/reports/overview/export-csv-link';
import OverviewSection from '@/components/reports/overview/overview-section';
import UserAvatar from '@/components/user-avatar';
import {
    AVATAR_INITIALS_CLASSES,
    STATUS_TONE_CLASSES,
    TABLE_HEAD_BAND_CLASSES,
    formatHoursMinutes,
} from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { formatPercentage } from '@/lib/reports';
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

const COLUMNS: readonly {
    key: SortKey;
    labelKey: string;
    alignEnd: boolean;
}[] = [
    { key: 'person', labelKey: 'reports.columns.person', alignEnd: false },
    { key: 'tracked', labelKey: 'reports.columns.tracked', alignEnd: true },
    { key: 'idle', labelKey: 'reports.columns.idle', alignEnd: true },
    { key: 'activity', labelKey: 'reports.columns.activity', alignEnd: false },
    { key: 'manual', labelKey: 'reports.columns.manual', alignEnd: true },
    { key: 'flags', labelKey: 'reports.columns.flags', alignEnd: false },
];

const FLAG_LABEL_KEYS: Record<ReportFlag, string> = {
    'below-expected': 'reports.overview.flags.belowExpected',
    'above-expected': 'reports.overview.flags.aboveExpected',
    'low-activity': 'reports.overview.flags.lowActivity',
    'high-manual': 'reports.overview.flags.highManual',
};

const FLAG_TONES: Record<ReportFlag, keyof typeof STATUS_TONE_CLASSES> = {
    'below-expected': 'warning',
    'above-expected': 'info',
    'low-activity': 'danger',
    'high-manual': 'warning',
};

const VISIBLE_FLAGS = 2;

const ROWS_PER_PAGE = 10;

const ROW_CLASSES =
    'grid grid-cols-[minmax(200px,1.4fr)_minmax(80px,1fr)_minmax(48px,0.7fr)_minmax(120px,1fr)_minmax(80px,1fr)_264px] items-center gap-x-6 px-6 tabular-nums';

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
    const { locale } = useFormat();

    if (percent === null) {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <span className="flex items-center gap-2">
            <span
                aria-hidden="true"
                className="relative h-1.5 w-[72px] shrink-0 rounded-full bg-muted"
            >
                <span
                    className="absolute inset-y-0 left-0 rounded-full bg-series-1"
                    style={{ width: `${Math.min(percent, 100)}%` }}
                />
            </span>
            <span className="min-w-[3ch] text-right">
                {formatPercentage(percent, locale)}
            </span>
        </span>
    );
}

function Flags({ flags }: { readonly flags: readonly ReportFlag[] }) {
    const { t } = useTranslation();

    if (flags.length === 0) {
        return <span className="text-muted-foreground">—</span>;
    }

    const hidden = flags.slice(VISIBLE_FLAGS);

    return (
        <span className="flex items-center gap-1">
            {flags.slice(0, VISIBLE_FLAGS).map((flag) => (
                <span
                    key={flag}
                    className={cn(
                        'inline-flex h-5 items-center rounded-full px-1.5 text-xs/4 font-bold tracking-[0.08em] whitespace-nowrap uppercase',
                        STATUS_TONE_CLASSES[FLAG_TONES[flag]],
                    )}
                >
                    {t(FLAG_LABEL_KEYS[flag])}
                </span>
            ))}
            {hidden.length > 0 ? (
                <span
                    title={hidden
                        .map((flag) => t(FLAG_LABEL_KEYS[flag]))
                        .join(', ')}
                    className="text-[13px]/[18px] font-medium text-muted-foreground"
                >
                    +{hidden.length}
                </span>
            ) : null}
        </span>
    );
}

function PersonCell({ person }: { readonly person: Readonly<OverviewPerson> }) {
    return (
        <div role="cell" className="flex min-w-0 items-center gap-2">
            <UserAvatar
                user={{ name: person.name, avatar: person.avatar }}
                className="size-7 shrink-0 rounded-[9px]"
                fallbackClassName={cn(
                    AVATAR_INITIALS_CLASSES,
                    'rounded-[9px] text-[11px]',
                )}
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
    const { t } = useTranslation();
    const { locale } = useFormat();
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
                    aria-label={t('reports.overview.activitySummary.title')}
                    className="min-w-[960px]"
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
                                const columnLabel = t(column.labelKey);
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
                                        className={cn(
                                            'flex',
                                            column.alignEnd && 'justify-end',
                                        )}
                                    >
                                        <button
                                            type="button"
                                            onClick={() => onSort(column.key)}
                                            className={cn(
                                                '-mx-1 inline-flex items-center gap-1 rounded-[2px] px-1 py-0.5 whitespace-nowrap uppercase transition-colors hover:text-white focus-visible:ring-2 focus-visible:ring-electric focus-visible:outline-none',
                                                isActive
                                                    ? 'text-white dark:text-[#f2f0f7]'
                                                    : 'text-[#e7e3f0] dark:text-[#f2f0f7]',
                                            )}
                                        >
                                            {columnLabel}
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

                    <div role="rowgroup">
                        {pageRows.map((person) => (
                            <div
                                key={person.id}
                                role="row"
                                className={cn(
                                    ROW_CLASSES,
                                    'min-h-[52px] border-b border-divider text-[13px]/[18px] font-medium text-body even:bg-muted/45 dark:even:bg-white/[0.025]',
                                )}
                            >
                                <PersonCell person={person} />
                                <div
                                    role="cell"
                                    className="text-right font-bold text-foreground"
                                >
                                    {formatHoursMinutes(
                                        person.trackedSeconds,
                                        locale,
                                    )}
                                </div>
                                <div role="cell" className="text-right">
                                    {formatPercentage(
                                        person.idlePercent,
                                        locale,
                                    )}
                                </div>
                                <div role="cell">
                                    <ActivityShare
                                        percent={person.activityPercent}
                                    />
                                </div>
                                <div role="cell" className="text-right">
                                    {formatHoursMinutes(
                                        person.manualSeconds,
                                        locale,
                                    )}
                                </div>
                                <div
                                    role="cell"
                                    className="min-w-0 overflow-x-auto"
                                >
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
                                'min-h-11 border-t border-input bg-accent py-2 text-sm/5 font-extrabold text-foreground dark:bg-white/[0.06]',
                            )}
                        >
                            <div role="cell">{t('reports.columns.total')}</div>
                            <div role="cell" className="text-right">
                                {formatHoursMinutes(
                                    totals.trackedSeconds,
                                    locale,
                                )}
                            </div>
                            <div role="cell" className="text-right">
                                {formatPercentage(totals.idlePercent, locale)}
                            </div>
                            <div role="cell">
                                {totals.activityPercent === null
                                    ? '—'
                                    : t('reports.overview.activityAverage', {
                                          percent: formatPercentage(
                                              totals.activityPercent,
                                              locale,
                                          ),
                                      })}
                            </div>
                            <div role="cell" className="text-right">
                                {formatHoursMinutes(
                                    totals.manualSeconds,
                                    locale,
                                )}
                            </div>
                            <div role="cell">
                                {t('reports.overview.flaggedCount', {
                                    count: totals.flaggedCount,
                                })}
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <ClientPaginationFooter
                page={currentPage}
                perPage={ROWS_PER_PAGE}
                total={rows.length}
                onPageChange={onPageChange}
            />
        </>
    );
}

export default function ActivitySummaryTable({
    organization,
    query,
    overview,
    caption,
}: Props) {
    const { t } = useTranslation();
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
        <OverviewSection
            title={t('reports.overview.activitySummary.title')}
            subtitle={caption}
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
            <div className="overflow-hidden rounded-2xl border border-border bg-card">
                <DashboardWidget
                    slot="overview"
                    fallback={<DataTableSkeleton />}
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
                </DashboardWidget>
            </div>
        </OverviewSection>
    );
}
