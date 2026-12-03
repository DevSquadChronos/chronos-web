import { ArrowDown, ArrowUp, ChevronsUpDown } from 'lucide-react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { SkeletonBlock } from '@/components/dashboard/section-card';
import SecurityEventRow, {
    SECURITY_COLUMNS,
} from '@/components/security/security-event-row';
import {
    Table,
    TableBody,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { cn } from '@/lib/utils';
import type {
    SecurityEventRow as SecurityEvent,
    SecurityFilters,
    SecuritySort,
} from '@/types/security';

const SKELETON_ROWS = ['first', 'second', 'third', 'fourth', 'fifth'];

type Props = {
    readonly events: SecurityEvent[];
    readonly organization: string;
    readonly timezone: string;
    readonly sort: SecurityFilters['sort'];
    readonly direction: SecurityFilters['direction'];
    readonly onSort: (column: SecuritySort) => void;
    readonly loading: boolean;
    readonly failure?: ReactNode;
    readonly empty: ReactNode;
    readonly footer?: ReactNode;
};

function SortableHead({
    column,
    label,
    sort,
    direction,
    onSort,
}: {
    readonly column: SecuritySort;
    readonly label: string;
    readonly sort: SecuritySort;
    readonly direction: 'asc' | 'desc';
    readonly onSort: (column: SecuritySort) => void;
}) {
    const isActive = column === sort;
    const SortIcon = isActive
        ? direction === 'asc'
            ? ArrowUp
            : ArrowDown
        : ChevronsUpDown;

    return (
        <TableHead
            aria-sort={
                isActive
                    ? direction === 'asc'
                        ? 'ascending'
                        : 'descending'
                    : undefined
            }
        >
            <button
                type="button"
                onClick={() => onSort(column)}
                className={cn(
                    '-mx-1 inline-flex items-center gap-1 rounded-[2px] px-1 py-0.5 whitespace-nowrap uppercase transition-colors hover:text-white focus-visible:ring-2 focus-visible:ring-electric focus-visible:outline-none dark:hover:text-white',
                    isActive
                        ? 'text-white dark:text-[#f2f0f7]'
                        : 'text-[#e7e3f0] dark:text-[#f2f0f7]',
                )}
            >
                {label}
                <SortIcon
                    aria-hidden="true"
                    className={cn(
                        'size-3',
                        !isActive && 'text-[#9ea4ba] dark:text-thistle',
                    )}
                />
            </button>
        </TableHead>
    );
}

export default function SecurityEventsTable({
    events,
    organization,
    timezone,
    sort,
    direction,
    onSort,
    loading,
    failure,
    empty,
    footer,
}: Props) {
    const { t } = useTranslation();
    const sortProps = { sort, direction, onSort };
    const message = failure ?? (events.length === 0 ? empty : null);

    return (
        <Table
            className="min-w-237.5 table-fixed"
            aria-busy={loading ? true : undefined}
            footer={loading || failure ? undefined : footer}
        >
            <caption className="sr-only">{t('Security events')}</caption>
            <colgroup>
                <col className="w-12" />
                <col className="w-32.5" />
                <col className="w-25" />
                <col className="w-32.5" />
                <col />
                <col className="w-[22%]" />
                <col className="w-27.5" />
                <col className="w-14" />
            </colgroup>
            <TableHeader>
                <TableRow>
                    <TableHead>
                        <span className="sr-only">{t('Details')}</span>
                    </TableHead>
                    <SortableHead
                        column="time"
                        label={t('Time', { context: 'moment' })}
                        {...sortProps}
                    />
                    <SortableHead
                        column="severity"
                        label={t('Severity')}
                        {...sortProps}
                    />
                    <SortableHead
                        column="type"
                        label={t('Type')}
                        {...sortProps}
                    />
                    <TableHead>{t('Event')}</TableHead>
                    <SortableHead
                        column="person"
                        label={t('Person')}
                        {...sortProps}
                    />
                    <SortableHead
                        column="status"
                        label={t('Status')}
                        {...sortProps}
                    />
                    <TableHead>
                        <span className="sr-only">{t('Actions')}</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {loading &&
                    SKELETON_ROWS.map((row) => (
                        <tr
                            key={row}
                            className="h-15 border-t border-divider first:border-t-0"
                        >
                            <td colSpan={SECURITY_COLUMNS} className="px-6">
                                <SkeletonBlock className="h-3 w-3/4" />
                            </td>
                        </tr>
                    ))}
                {!loading &&
                    failure === undefined &&
                    events.map((event) => (
                        <SecurityEventRow
                            key={event.id}
                            event={event}
                            organization={organization}
                            timezone={timezone}
                        />
                    ))}
                {!loading && message !== null && (
                    <tr>
                        <td colSpan={SECURITY_COLUMNS} className="p-0">
                            {message}
                        </td>
                    </tr>
                )}
            </TableBody>
        </Table>
    );
}
