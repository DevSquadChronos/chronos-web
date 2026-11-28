import { Clock, MonitorCheck } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import MetricBar from '@/components/dashboard/metric-bar';
import { TextSkeleton } from '@/components/dashboard/section-card';
import InfoTip from '@/components/info-tip';
import {
    FEATURED_SURFACE_CLASSES,
    UNAVAILABLE_METRICS,
    formatDashboardDuration,
    formatPercent,
} from '@/lib/dashboard';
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
    hint,
}: {
    readonly label: string;
    readonly icon: LucideIcon;
    readonly value: string;
    readonly meta: string;
    readonly isFeatured?: boolean;
    readonly hint?: Readonly<{ label: string; text: string }>;
}) {
    const labelText = (
        <p
            className={cn(
                'text-xs/4 font-bold tracking-[0.12em] uppercase',
                isFeatured ? 'text-thistle' : 'text-muted-foreground',
            )}
        >
            {label}
        </p>
    );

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
                {hint === undefined ? (
                    labelText
                ) : (
                    <div className="-my-1 flex min-w-0 items-center gap-0.5">
                        {labelText}
                        <InfoTip
                            label={hint.label}
                            className={
                                isFeatured
                                    ? 'text-thistle hover:text-white'
                                    : undefined
                            }
                        >
                            {hint.text}
                        </InfoTip>
                    </div>
                )}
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
    productiveEmptyMeta = 'No activity yet',
    children,
}: Props) {
    const productiveMeta =
        trackedSeconds === 0
            ? productiveEmptyMeta
            : `${formatPercent(UNAVAILABLE_METRICS.productiveSeconds, trackedSeconds)} of tracked time`;

    return (
        <div className="grid grid-cols-[repeat(auto-fit,minmax(min(540px,100%),1fr))] gap-4">
            <div className="grid grid-cols-[repeat(auto-fit,minmax(min(220px,100%),1fr))] gap-4">
                <MetricCard
                    isFeatured
                    label="Time tracked"
                    icon={Clock}
                    value={
                        isLoading
                            ? '—'
                            : formatDashboardDuration(trackedSeconds)
                    }
                    meta={isLoading ? 'Loading…' : trackedCaption}
                />
                <MetricCard
                    label="Productive usage"
                    icon={MonitorCheck}
                    value={
                        isLoading
                            ? '—'
                            : formatDashboardDuration(
                                  UNAVAILABLE_METRICS.productiveSeconds,
                              )
                    }
                    meta={isLoading ? 'Loading…' : productiveMeta}
                />
            </div>

            <div className="rounded-2xl border border-border bg-card p-6">
                {isLoading ? (
                    <TextSkeleton />
                ) : (
                    <div className="grid grid-cols-[repeat(auto-fit,minmax(160px,1fr))] gap-4">
                        <MetricBar
                            label="Meeting time"
                            seconds={meetingSeconds}
                            totalSeconds={trackedSeconds}
                        />
                        <MetricBar
                            label="Idle minutes"
                            seconds={idleSeconds}
                            totalSeconds={trackedSeconds}
                        />
                        <MetricBar
                            label="Unproductive usage"
                            seconds={UNAVAILABLE_METRICS.unproductiveSeconds}
                            totalSeconds={trackedSeconds}
                            tone="danger"
                        />
                        <MetricBar
                            label="Manual time"
                            seconds={manualSeconds}
                            totalSeconds={trackedSeconds}
                            tone="adjusted"
                        />
                        <MetricBar
                            label="Mobile time"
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
