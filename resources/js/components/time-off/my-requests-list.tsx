import { Plane, Undo2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useTimeOffLabels } from '@/hooks/use-time-off-labels';
import { useFormat } from '@/lib/format';
import { formatRequestedAgo } from '@/lib/time-off';
import type { PtoRequestRow, PtoRequestStatus } from '@/types/time-off';

type Props = {
    readonly requests: readonly PtoRequestRow[];
    readonly onWithdraw: (row: PtoRequestRow) => void;
};

export const STATUS_BADGES: Record<
    PtoRequestStatus,
    {
        labelKey: string;
        labelContext?: string;
        variant: 'amber' | 'green' | 'red';
    }
> = {
    pending: { labelKey: 'Pending', labelContext: 'status', variant: 'amber' },
    approved: {
        labelKey: 'Approved',
        labelContext: 'status',
        variant: 'green',
    },
    declined: { labelKey: 'Rejected', labelContext: 'status', variant: 'red' },
};

export function MyRequestsSkeleton() {
    return (
        <ul className="divide-y divide-border" aria-busy="true">
            {[0, 1, 2].map((row) => (
                <li
                    key={row}
                    className="flex items-center justify-between gap-3 py-3"
                >
                    <div className="grid gap-2">
                        <Skeleton className="h-4 w-32" />
                        <Skeleton className="h-3 w-24" />
                    </div>
                    <Skeleton className="h-5 w-20 rounded-full" />
                </li>
            ))}
        </ul>
    );
}

export default function MyRequestsList({ requests, onWithdraw }: Props) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const labels = useTimeOffLabels();

    if (requests.length === 0) {
        return (
            <SectionEmptyState
                icon={Plane}
                title={t('No time off requested')}
                body={t('Pick a day on the calendar to request it.')}
            />
        );
    }

    return (
        <ul className="divide-y divide-border" data-test="my-requests">
            {requests.map((request) => {
                const badge = STATUS_BADGES[request.status];

                return (
                    <li
                        key={request.id}
                        data-status={request.status}
                        className="group flex items-start justify-between gap-3 py-3"
                    >
                        <div className="grid min-w-0 gap-0.5">
                            <p className="text-sm font-semibold text-foreground">
                                {labels.period(request)}
                            </p>
                            <p className="text-xs font-medium text-muted-foreground">
                                {labels.length(request)} ·{' '}
                                {labels.hours(request.expectedSeconds)}
                            </p>
                            {request.reason !== null && (
                                <p
                                    className="mt-1 text-xs [overflow-wrap:anywhere] whitespace-pre-line text-danger-700 dark:text-danger-300"
                                    data-test="time-off-rejection-reason"
                                >
                                    {t('Reason: {{reason}}', {
                                        reason: request.reason,
                                    })}
                                </p>
                            )}
                        </div>

                        <div className="flex shrink-0 items-center gap-3">
                            <Badge
                                variant={badge.variant}
                                className="tracking-[0.08em] uppercase"
                            >
                                {t(badge.labelKey, {
                                    context: badge.labelContext,
                                })}
                            </Badge>

                            {request.requestedAt !== null && (
                                <span className="w-16 text-right text-xs font-medium text-muted-foreground tabular-nums">
                                    {formatRequestedAgo(
                                        request.requestedAt,
                                        locale,
                                    ) ?? t('Just now')}
                                </span>
                            )}

                            {request.canCancel ? (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon-sm"
                                    aria-label={t(
                                        'Withdraw request for {{period}}',
                                        { period: labels.period(request) },
                                    )}
                                    title={t('Withdraw request')}
                                    onClick={() => onWithdraw(request)}
                                    className="transition-opacity group-focus-within:opacity-100 focus-visible:opacity-100 [@media(hover:hover)]:opacity-0 [@media(hover:hover)]:group-hover:opacity-100"
                                >
                                    <Undo2 className="size-4" />
                                </Button>
                            ) : (
                                <span className="size-8" aria-hidden="true" />
                            )}
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}
