import { formatPercent } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';

export type MetricTone =
    | 'series'
    | 'danger'
    | 'warning'
    | 'success'
    | 'neutral'
    | 'worked'
    | 'adjusted'
    | 'pto';

export const METRIC_FILL_COLORS: Record<MetricTone, string> = {
    worked: 'bg-timeline-worked',
    adjusted: 'bg-timeline-adjusted',
    pto: 'bg-timeline-pto',
    series: 'bg-series-1',
    danger: 'bg-destructive',
    warning: 'bg-warning',
    success: 'bg-success',
    neutral: 'bg-input',
};

type Props = {
    readonly label: string;
    readonly seconds: number;
    readonly totalSeconds: number;
    readonly tone?: MetricTone;
    readonly valueLabel?: string;
};

export default function MetricBar({
    label,
    seconds,
    totalSeconds,
    tone = 'series',
    valueLabel,
}: Props) {
    const { duration } = useFormat();
    const width =
        totalSeconds > 0 ? Math.min(100, (seconds / totalSeconds) * 100) : 0;

    return (
        <div className="flex min-w-0 items-start justify-between gap-3">
            <div className="flex min-w-0 flex-col gap-2.5">
                <p className="truncate text-sm font-semibold text-foreground">
                    {label}
                </p>
                <div
                    className="h-1.5 w-[72px] overflow-hidden rounded-[2px] bg-muted"
                    aria-hidden="true"
                >
                    <div
                        className={cn(
                            'h-full rounded-[2px]',
                            METRIC_FILL_COLORS[tone],
                        )}
                        style={{ width: `${width}%` }}
                    />
                </div>
            </div>

            <div className="flex shrink-0 flex-col items-end gap-0.5">
                <p className="text-sm font-semibold text-foreground tabular-nums">
                    {valueLabel ?? duration(seconds)}
                </p>
                <p className="text-[13px]/[18px] font-medium text-muted-foreground tabular-nums">
                    {formatPercent(seconds, totalSeconds)}
                </p>
            </div>
        </div>
    );
}
