import { CalendarOff } from 'lucide-react';
import { useMemo, useState } from 'react';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import ExpandButton from '@/components/expand-button';
import {
    DetailRow,
    HeadRow,
    NestedRow,
    NestedTable,
    ROW_BASE_CLASSES,
} from '@/components/reports/hours-by-project/hours-by-project-table';
import ManualTimeHeading from '@/components/reports/manual-time/manual-time-heading';
import { formatDateRange } from '@/lib/calendar';
import { formatDashboardDuration } from '@/lib/dashboard';
import { MANUAL_TIME_FRAME_CLASSES } from '@/lib/manual-time';
import { cn } from '@/lib/utils';
import type { PaidTimeOffReport, PaidTimeOffRow } from '@/types/reports';

type Props = {
    readonly report: PaidTimeOffReport;
};

type SortKey = 'person' | 'requests' | 'seconds';

type Sort = {
    readonly key: SortKey;
    readonly direction: 'asc' | 'desc';
};

function sortRows(
    rows: readonly PaidTimeOffRow[],
    { key, direction }: Readonly<Sort>,
): PaidTimeOffRow[] {
    const sign = direction === 'asc' ? 1 : -1;

    return [...rows].sort((a, b) => {
        const byName = a.name.localeCompare(b.name);

        return key === 'person'
            ? sign * byName
            : sign * (a[key] - b[key]) || byName;
    });
}

const ROW_COLUMNS =
    'grid-cols-[24px_minmax(200px,1.6fr)_minmax(96px,1fr)_minmax(112px,1fr)]';

const BODY_ROW_CLASSES =
    'min-h-[52px] py-2 text-[13px]/[18px] font-medium text-body transition-colors not-last:border-b not-last:border-divider hover:bg-muted/60 dark:hover:bg-white/[0.04]';

function PersonRows({
    row,
    expanded,
    onToggle,
}: {
    readonly row: Readonly<PaidTimeOffRow>;
    readonly expanded: boolean;
    readonly onToggle: () => void;
}) {
    const panelId = `paid-time-off-person-${row.userId}`;

    return (
        <>
            <div
                role="row"
                className={cn(ROW_BASE_CLASSES, ROW_COLUMNS, BODY_ROW_CLASSES)}
            >
                <div role="cell">
                    <ExpandButton
                        panelId={panelId}
                        expanded={expanded}
                        label={row.name}
                        onToggle={onToggle}
                    />
                </div>
                <div role="cell" className="truncate text-foreground">
                    {row.name}
                </div>
                <div role="cell" className="text-right">
                    {row.requests}
                </div>
                <div
                    role="cell"
                    className="text-right font-bold whitespace-nowrap text-foreground"
                >
                    {formatDashboardDuration(row.seconds)}
                </div>
            </div>
            {expanded ? (
                <DetailRow panelId={panelId}>
                    <NestedTable
                        caption={`Paid time off periods of ${row.name}`}
                        labels={[
                            { label: 'Period' },
                            { label: 'Requests', end: true },
                            { label: 'Paid time off', end: true },
                        ]}
                    >
                        {row.periods.map((period) => (
                            <NestedRow key={period.from}>
                                <div role="cell" className="min-w-0 truncate">
                                    {formatDateRange(period.from, period.to)}
                                </div>
                                <div role="cell" className="text-right">
                                    {period.requests}
                                </div>
                                <div
                                    role="cell"
                                    className="text-right font-bold whitespace-nowrap text-foreground"
                                >
                                    {formatDashboardDuration(period.seconds)}
                                </div>
                            </NestedRow>
                        ))}
                    </NestedTable>
                </DetailRow>
            ) : null}
        </>
    );
}

export default function PaidTimeOffTable({ report }: Props) {
    const { rows, totals } = report;
    const [expanded, setExpanded] = useState<ReadonlySet<number>>(new Set());
    const [sort, setSort] = useState<Sort>({ key: 'person', direction: 'asc' });
    const sortedRows = useMemo(() => sortRows(rows, sort), [rows, sort]);

    const sortFor = (key: SortKey) => ({
        direction: sort.key === key ? sort.direction : null,
        onToggle: () =>
            setSort((current) =>
                current.key === key
                    ? {
                          key,
                          direction:
                              current.direction === 'asc' ? 'desc' : 'asc',
                      }
                    : { key, direction: key === 'person' ? 'asc' : 'desc' },
            ),
    });

    const toggle = (userId: number) =>
        setExpanded((current) => {
            const next = new Set(current);

            if (!next.delete(userId)) {
                next.add(userId);
            }

            return next;
        });

    return (
        <section className="flex flex-col gap-3">
            <ManualTimeHeading
                title="Paid time off"
                description="People with paid time off in this period: how many requests they had and the total time. Expand a person to see each period. It is not counted as tracked or manual time."
            />

            <div className={MANUAL_TIME_FRAME_CLASSES}>
                {rows.length === 0 ? (
                    <SectionEmptyState
                        icon={CalendarOff}
                        framed={false}
                        title="No paid time off"
                        body="Nobody in these filters has paid time off in this period."
                    />
                ) : (
                    <div className="overflow-x-auto">
                        <div
                            role="table"
                            aria-label="Paid time off"
                            className="min-w-[480px]"
                        >
                            <div role="rowgroup">
                                <HeadRow
                                    columns={ROW_COLUMNS}
                                    labels={[
                                        {
                                            label: 'Person',
                                            sort: sortFor('person'),
                                        },
                                        {
                                            label: 'Requests',
                                            end: true,
                                            sort: sortFor('requests'),
                                        },
                                        {
                                            label: 'Paid time off',
                                            end: true,
                                            sort: sortFor('seconds'),
                                        },
                                    ]}
                                />
                            </div>

                            <div role="rowgroup">
                                {sortedRows.map((row) => (
                                    <PersonRows
                                        key={row.userId}
                                        row={row}
                                        expanded={expanded.has(row.userId)}
                                        onToggle={() => toggle(row.userId)}
                                    />
                                ))}
                            </div>

                            <div role="rowgroup">
                                <div
                                    role="row"
                                    className={cn(
                                        ROW_BASE_CLASSES,
                                        ROW_COLUMNS,
                                        'min-h-11 border-t border-input bg-accent py-2 text-sm/5 font-extrabold text-foreground dark:bg-white/[0.06]',
                                    )}
                                >
                                    <div role="presentation" />
                                    <div role="cell" className="truncate">
                                        Total · {totals.people}{' '}
                                        {totals.people === 1
                                            ? 'person'
                                            : 'people'}
                                    </div>
                                    <div role="cell" className="text-right">
                                        {totals.requests}
                                    </div>
                                    <div
                                        role="cell"
                                        className="text-right whitespace-nowrap"
                                    >
                                        {formatDashboardDuration(
                                            totals.seconds,
                                        )}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </section>
    );
}
