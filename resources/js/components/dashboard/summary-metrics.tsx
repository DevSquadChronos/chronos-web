import { Clock, MonitorCheck } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import MetricBar from '@/components/dashboard/metric-bar';
import { TextSkeleton } from '@/components/dashboard/section-card';
import {
    FEATURED_SURFACE_CLASSES,
    UNAVAILABLE_METRICS,
    formatPercent,
} from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';

type Props = {
    readonly trackedSeconds: number;
    readonly manualSeconds: number;
    readonly idleSeconds: number;
    readonly meetingSeconds: number;
    readonly trackedCaption: string;
    readonly isLoading?: boolean;
    readonly productiveEmptyMeta?: string;
    readonly children?: ReactNode;
};

export function MetricCard({
    label,
    icon: Icon,
    value,
    meta,
    isFeatured = false,
}: {
    readonly label: string;
    readonly icon: LucideIcon;
    readonly value: string;
    readonly meta: string;
    readonly isFeatured?: boolean;
}) {
    return (
        <div
            className={cn(
                '@container flex min-w-0 flex-col gap-2 rounded-2xl p-6',
                isFeatured
                    ? FEATURED_SURFACE_CLASSES
                    : 'border border-border bg-card',
            )}
        >
            <div className="flex items-start justify-between gap-3">
                <p
                    className={cn(
                        'text-xs/4 font-bold tracking-[0.12em] uppercase',
                        isFeatured ? 'text-thistle' : 'text-muted-foreground',
                    )}
                >
                    {label}
                </p>
                <Icon
                    aria-hidden="true"
                    className={cn(
                        'size-[18px] shrink-0',
                        isFeatured ? 'text-thistle' : 'text-brand',
                    )}
                />
            </div>
            <p
                className={cn(
                    'font-sans text-[clamp(22px,14cqi,30px)]/9 font-extrabold tracking-[-0.03em] whitespace-nowrap tabular-nums',
                    isFeatured ? 'text-white' : 'text-foreground',
                )}
            >
                {value}
            </p>
            <p
                className={cn(
                    'text-[13px]/[18px] font-medium tabular-nums',
                    isFeatured ? 'text-thistle' : 'text-muted-foreground',
                )}
            >
                {meta}
            </p>
        </div>
    );
}

export default function SummaryMetrics({
    trackedSeconds,
    manualSeconds,
    idleSeconds,
    meetingSeconds,
    trackedCaption,
    isLoading = false,
    productiveEmptyMeta,
    children,
}: Props) {
    const { t } = useTranslation();
    const { duration } = useFormat();
    const productiveMeta =
        trackedSeconds === 0
            ? (productiveEmptyMeta ?? t('dashboard.summary.noActivity'))
            : t('dashboard.summary.percentOfTracked', {
                  percent: formatPercent(
                      UNAVAILABLE_METRICS.productiveSeconds,
                      trackedSeconds,
                  ),
              });

    return (
        <div className="grid grid-cols-[repeat(auto-fit,minmax(min(540px,100%),1fr))] gap-4">
            <div className="grid grid-cols-[repeat(auto-fit,minmax(min(220px,100%),1fr))] gap-4">
                <MetricCard
                    isFeatured
                    label={t('dashboard.summary.timeTracked')}
                    icon={Clock}
                    value={isLoading ? '—' : duration(trackedSeconds)}
                    meta={isLoading ? t('common.loading') : trackedCaption}
                />
                <MetricCard
                    label={t('dashboard.summary.productiveUsage')}
                    icon={MonitorCheck}
                    value={
                        isLoading
                            ? '—'
                            : duration(UNAVAILABLE_METRICS.productiveSeconds)
                    }
                    meta={isLoading ? t('common.loading') : productiveMeta}
                />
            </div>

            <div className="rounded-2xl border border-border bg-card p-6">
                {isLoading ? (
                    <TextSkeleton />
                ) : (
                    <div className="grid grid-cols-[repeat(auto-fit,minmax(160px,1fr))] gap-4">
                        <MetricBar
                            label={t('dashboard.summary.meetingTime')}
                            seconds={meetingSeconds}
                            totalSeconds={trackedSeconds}
                        />
                        <MetricBar
                            label={t('dashboard.summary.idleMinutes')}
                            seconds={idleSeconds}
                            totalSeconds={trackedSeconds}
                        />
                        <MetricBar
                            label={t('dashboard.summary.unproductiveUsage')}
                            seconds={UNAVAILABLE_METRICS.unproductiveSeconds}
                            totalSeconds={trackedSeconds}
                            tone="danger"
                        />
                        <MetricBar
                            label={t('dashboard.summary.manualTime')}
                            seconds={manualSeconds}
                            totalSeconds={trackedSeconds}
                            tone="warning"
                        />
                        <MetricBar
                            label={t('dashboard.summary.mobileTime')}
                            seconds={UNAVAILABLE_METRICS.mobileSeconds}
                            totalSeconds={trackedSeconds}
                        />
                        {children}
                    </div>
                )}
            </div>
        </div>
    );
}
