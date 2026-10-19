import type { ReactNode } from 'react';
import MetricBar from '@/components/dashboard/metric-bar';
import {
    UNAVAILABLE_METRICS,
    formatDashboardDuration,
    formatPercent,
} from '@/lib/dashboard';

type Props = {
    readonly trackedSeconds: number;
    readonly manualSeconds: number;
    readonly idleSeconds: number;
    readonly trackedCaption: string;
    readonly trackedLinkText?: string;
    readonly productiveLinkText?: string;
    readonly children?: ReactNode;
};

function HeroMetric({
    label,
    value,
    caption,
    linkText,
}: {
    readonly label: string;
    readonly value: string;
    readonly caption: string;
    readonly linkText?: string;
}) {
    return (
        <div className="flex min-w-0 flex-[1_1_220px] flex-col gap-1">
            <p className="text-sm font-medium text-slate-600 dark:text-slate-400">
                {label}
            </p>
            <p className="text-4xl/11 font-semibold tracking-[-0.02em] text-foreground tabular-nums">
                {value}
            </p>
            <p className="text-xs text-slate-600 tabular-nums dark:text-slate-400">
                {caption}
            </p>
            {linkText === undefined ? null : (
                <button
                    type="button"
                    className="mt-3 self-start rounded-sm text-sm font-medium text-indigo-600 hover:text-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none dark:text-indigo-400 dark:hover:text-indigo-300 dark:focus-visible:ring-indigo-400"
                >
                    {linkText}
                </button>
            )}
        </div>
    );
}

export default function SummaryMetrics({
    trackedSeconds,
    manualSeconds,
    idleSeconds,
    trackedCaption,
    trackedLinkText,
    productiveLinkText,
    children,
}: Props) {
    return (
        <div className="flex flex-wrap gap-x-12 gap-y-8">
            <HeroMetric
                label="Time tracked"
                value={formatDashboardDuration(trackedSeconds)}
                caption={trackedCaption}
                linkText={trackedLinkText}
            />
            <HeroMetric
                label="Productive usage"
                value={formatDashboardDuration(
                    UNAVAILABLE_METRICS.productiveSeconds,
                )}
                caption={`${formatPercent(UNAVAILABLE_METRICS.productiveSeconds, trackedSeconds)} of tracked time`}
                linkText={productiveLinkText}
            />

            <div className="grid min-w-0 flex-[3_1_520px] grid-cols-[repeat(auto-fit,minmax(140px,1fr))] content-start gap-x-6 gap-y-6">
                <MetricBar
                    label="Meeting time"
                    info="Time in calendar meetings"
                    seconds={UNAVAILABLE_METRICS.meetingSeconds}
                    totalSeconds={trackedSeconds}
                />
                <MetricBar
                    label="Idle time"
                    info="No keyboard or mouse activity"
                    seconds={idleSeconds}
                    totalSeconds={trackedSeconds}
                />
                <MetricBar
                    label="Unproductive usage"
                    info="Apps and sites flagged as unproductive"
                    seconds={UNAVAILABLE_METRICS.unproductiveSeconds}
                    totalSeconds={trackedSeconds}
                    tone="danger"
                />
                <MetricBar
                    label="Manual time"
                    info="Time added by hand"
                    seconds={manualSeconds}
                    totalSeconds={trackedSeconds}
                    tone="warning"
                />
                <MetricBar
                    label="Mobile time"
                    info="Time tracked from the mobile app"
                    seconds={UNAVAILABLE_METRICS.mobileSeconds}
                    totalSeconds={trackedSeconds}
                />
                {children}
            </div>
        </div>
    );
}
