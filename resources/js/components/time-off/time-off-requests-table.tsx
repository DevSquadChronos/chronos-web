import { Check } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import UserAvatar from '@/components/user-avatar';
import { useTimeOffLabels } from '@/hooks/use-time-off-labels';
import { useFormat } from '@/lib/format';
import type { PtoApprovalRow } from '@/types/time-off';

type Variant = 'to-approve' | 'approved';

type Props = {
    readonly variant: Variant;
    readonly timezone: string;
    readonly rows: readonly PtoApprovalRow[] | undefined;
    readonly empty: {
        readonly icon: LucideIcon;
        readonly title: string;
        readonly body: string;
    };
    readonly onApprove?: (row: PtoApprovalRow) => void;
    readonly onReject?: (row: PtoApprovalRow) => void;
};

const COLUMN_COUNT = 5;

export default function TimeOffRequestsTable({
    variant,
    timezone,
    rows,
    empty,
    onApprove,
    onReject,
}: Props) {
    const { t } = useTranslation();
    const { date } = useFormat();
    const yearIn = (value: Date | string): string =>
        date(value, { year: 'numeric', timeZone: timezone });
    const decidedOn = (decidedAt: string): string =>
        date(decidedAt, {
            day: 'numeric',
            month: 'short',
            year:
                yearIn(decidedAt) === yearIn(new Date())
                    ? undefined
                    : 'numeric',
            timeZone: timezone,
        });
    const labels = useTimeOffLabels();

    return (
        <Table
            className="min-w-[860px]"
            data-test={`time-off-${variant}-table`}
        >
            <TableHeader>
                <TableRow>
                    <TableHead className="min-w-[200px]">
                        {t('Person')}
                    </TableHead>
                    <TableHead className="min-w-[150px]">
                        {t('Dates')}
                    </TableHead>
                    <TableHead className="min-w-[160px]">
                        {t('Length')}
                    </TableHead>
                    <TableHead className="w-20 text-right">
                        {t('Hours')}
                    </TableHead>
                    {variant === 'approved' ? (
                        <TableHead className="min-w-[200px]">
                            {t('Approved', { context: 'column' })}
                        </TableHead>
                    ) : (
                        <TableHead className="w-[196px]">
                            <span className="sr-only">{t('Actions')}</span>
                        </TableHead>
                    )}
                </TableRow>
            </TableHeader>
            <TableBody>
                {rows === undefined ? (
                    [0, 1, 2].map((row) => (
                        <TableRow key={row} aria-busy="true">
                            {Array.from({ length: COLUMN_COUNT }, (_, cell) => (
                                <TableCell key={cell} className="py-4">
                                    <Skeleton className="h-4 w-full max-w-32" />
                                </TableCell>
                            ))}
                        </TableRow>
                    ))
                ) : rows.length === 0 ? (
                    <TableEmpty colSpan={COLUMN_COUNT} className="p-4">
                        <SectionEmptyState
                            icon={empty.icon}
                            title={empty.title}
                            body={empty.body}
                            framed={false}
                        />
                    </TableEmpty>
                ) : (
                    rows.map((row) => (
                        <TableRow key={row.id} data-request={row.id}>
                            <TableCell className="py-3">
                                <div className="flex items-center gap-3">
                                    <UserAvatar
                                        user={row.requester}
                                        size="sm"
                                    />
                                    <span className="font-semibold text-foreground">
                                        {row.requester.name}
                                    </span>
                                </div>
                            </TableCell>
                            <TableCell className="py-3">
                                {labels.period(row)}
                            </TableCell>
                            <TableCell className="py-3">
                                {labels.length(row)}
                            </TableCell>
                            <TableCell className="py-3 text-right font-bold text-foreground tabular-nums">
                                {labels.hours(row.expectedSeconds)}
                            </TableCell>
                            {variant === 'approved' ? (
                                <TableCell className="py-3">
                                    {row.decidedAt === null
                                        ? null
                                        : decidedOn(row.decidedAt)}
                                    {row.approver === null
                                        ? null
                                        : ` · ${row.approver.name}`}
                                </TableCell>
                            ) : (
                                <TableCell className="py-3">
                                    <div className="flex justify-end gap-2">
                                        {row.canDecline && onReject && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                aria-label={t(
                                                    'Reject {{name}}, {{period}}',
                                                    {
                                                        name: row.requester
                                                            .name,
                                                        period: labels.period(
                                                            row,
                                                        ),
                                                    },
                                                )}
                                                onClick={() => onReject(row)}
                                            >
                                                {t('Reject')}
                                            </Button>
                                        )}
                                        {row.canApprove && onApprove && (
                                            <Button
                                                type="button"
                                                variant="secondary"
                                                size="sm"
                                                aria-label={t(
                                                    'Approve {{name}}, {{period}}',
                                                    {
                                                        name: row.requester
                                                            .name,
                                                        period: labels.period(
                                                            row,
                                                        ),
                                                    },
                                                )}
                                                onClick={() => onApprove(row)}
                                            >
                                                <Check aria-hidden="true" />
                                                {t('Approve')}
                                            </Button>
                                        )}
                                    </div>
                                </TableCell>
                            )}
                        </TableRow>
                    ))
                )}
            </TableBody>
        </Table>
    );
}
