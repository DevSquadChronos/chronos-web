import { usePage } from '@inertiajs/react';
import { Lightbulb } from 'lucide-react';
import SectionCard, {
    ChartSkeleton,
} from '@/components/dashboard/section-card';
import { cn } from '@/lib/utils';
import type { CompanyDashboardPageProps } from '@/types/company-dashboard';
import { formatHours, formatPercentValue } from './format';
import NotAvailableYet from './not-available-yet';

const CATEGORY = {
    project: { label: 'Project work', color: 'bg-series-1' },
    idle: { label: 'Idle', color: 'bg-slate-400 dark:bg-slate-500' },
} as const;

function Allocation() {
    const { timeAllocation } = usePage<CompanyDashboardPageProps>().props;

    if (timeAllocation === undefined) {
        return null;
    }

    return (
        <div className="flex flex-col gap-5">
            <div
                className="flex h-3 w-full overflow-hidden rounded-full bg-muted"
                aria-hidden="true"
            >
                {timeAllocation.categories.map((category) => (
                    <div
                        key={category.key}
                        className={cn('h-full', CATEGORY[category.key].color)}
                        style={{ width: `${category.sharePercent}%` }}
                    />
                ))}
            </div>

            <ul className="flex flex-col gap-3">
                {timeAllocation.categories.map((category) => (
                    <li
                        key={category.key}
                        className="flex items-center gap-3 text-sm"
                    >
                        <span
                            className={cn(
                                'size-2.5 shrink-0 rounded-full',
                                CATEGORY[category.key].color,
                            )}
                            aria-hidden="true"
                        />
                        <span className="flex-1 font-medium text-foreground">
                            {CATEGORY[category.key].label}
                        </span>
                        <span className="text-muted-foreground tabular-nums">
                            {formatHours(category.seconds)}
                        </span>
                        <span className="w-10 text-right font-semibold tabular-nums">
                            {formatPercentValue(category.sharePercent)}
                        </span>
                    </li>
                ))}
                <li className="flex items-center gap-3 text-sm">
                    <span
                        className="size-2.5 shrink-0 rounded-full border border-dashed border-muted-foreground"
                        aria-hidden="true"
                    />
                    <span className="flex-1 font-medium text-foreground">
                        Meetings
                    </span>
                    <NotAvailableYet compact />
                </li>
            </ul>

            {timeAllocation.insight === null ? null : (
                <p className="flex items-start gap-2 rounded-xl bg-accent px-4 py-3 text-[13px]/[18px] font-medium text-accent-foreground">
                    <Lightbulb
                        className="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />
                    {formatPercentValue(timeAllocation.insight.sharePercent)} of
                    tracked time is idle, most of it in{' '}
                    {timeAllocation.insight.team}.
                </p>
            )}
        </div>
    );
}

export default function TimeAllocationCard() {
    const { timeAllocation } = usePage<CompanyDashboardPageProps>().props;

    return (
        <SectionCard
            title="Time allocation"
            subtitle={
                timeAllocation === undefined
                    ? 'Share of tracked time'
                    : `Share of ${formatHours(timeAllocation.trackedSeconds)} tracked`
            }
            slot="timeAllocation"
            fallback={<ChartSkeleton />}
        >
            <Allocation />
        </SectionCard>
    );
}
