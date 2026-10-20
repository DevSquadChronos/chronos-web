import { Info } from 'lucide-react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { formatDashboardDuration, formatPercent } from '@/lib/dashboard';
import { cn } from '@/lib/utils';

export type MetricTone = 'brand' | 'danger' | 'warning' | 'success' | 'neutral';

export const METRIC_FILL_COLORS: Record<MetricTone, string> = {
    brand: 'bg-indigo-500 dark:bg-indigo-400',
    danger: 'bg-danger-500 dark:bg-danger-400',
    warning: 'bg-amber-400 dark:bg-amber-500',
    success: 'bg-green-500 dark:bg-green-400',
    neutral: 'bg-slate-400 dark:bg-slate-500',
};

type Props = {
    readonly label: string;
    readonly info?: string;
    readonly seconds: number;
    readonly totalSeconds: number;
    readonly tone?: MetricTone;
    readonly valueLabel?: string;
};

export default function MetricBar({
    label,
    info,
    seconds,
    totalSeconds,
    tone = 'brand',
    valueLabel,
}: Props) {
    const width =
        totalSeconds > 0 ? Math.min(100, (seconds / totalSeconds) * 100) : 0;

    return (
        <div className="flex min-w-0 flex-col gap-2">
            <div className="flex items-center gap-1">
                <p className="text-xs text-slate-600 dark:text-slate-400">
                    {label}
                </p>
                {info === undefined ? null : (
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <button
                                type="button"
                                aria-label={`About ${label}`}
                                className="text-slate-400 transition-colors hover:text-slate-600 dark:text-slate-500 dark:hover:text-slate-300"
                            >
                                <Info className="size-3.5" />
                            </button>
                        </TooltipTrigger>
                        <TooltipContent>{info}</TooltipContent>
                    </Tooltip>
                )}
            </div>

            <div className="flex items-baseline justify-between gap-2">
                <p className="text-lg font-semibold text-foreground tabular-nums">
                    {valueLabel ?? formatDashboardDuration(seconds)}
                </p>
                <p className="text-xs text-slate-600 tabular-nums dark:text-slate-400">
                    {formatPercent(seconds, totalSeconds)}
                </p>
            </div>

            <div
                className="h-1 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700"
                aria-hidden="true"
            >
                <div
                    className={cn(
                        'h-full rounded-full',
                        METRIC_FILL_COLORS[tone],
                    )}
                    style={{ width: `${width}%` }}
                />
            </div>
        </div>
    );
}
