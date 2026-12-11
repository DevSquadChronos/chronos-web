import { usePage } from '@inertiajs/react';
import { AppWindow, Globe, MonitorSmartphone } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { METRIC_FILL_COLORS } from '@/components/dashboard/metric-bar';
import type { MetricTone } from '@/components/dashboard/metric-bar';
import SectionEmptyState, {
    NothingToShowYet,
} from '@/components/dashboard/section-empty-state';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { DashboardUsageItem } from '@/types/dashboard';

type PageProps = {
    summary: { trackedSeconds: number };
};

type Props = {
    readonly items: readonly DashboardUsageItem[];
    readonly tone?: MetricTone;
    readonly emptyTitle: string;
    readonly emptyBody: string;
    readonly emptyIcon?: LucideIcon;
    readonly emptyFramed?: boolean;
    readonly quietBody?: string;
};

export default function UsageListSection({
    items,
    tone = 'series',
    emptyTitle,
    emptyBody,
    emptyIcon = MonitorSmartphone,
    emptyFramed = true,
    quietBody,
}: Props) {
    const { summary } = usePage<PageProps>().props;
    const { duration } = useFormat();

    if (items.length === 0) {
        return summary.trackedSeconds === 0 ? (
            <NothingToShowYet body={quietBody} />
        ) : (
            <SectionEmptyState
                icon={emptyIcon}
                tone="no-results"
                framed={emptyFramed}
                title={emptyTitle}
                body={emptyBody}
            />
        );
    }

    const topSeconds = items[0].seconds;

    return (
        <ul className="flex flex-col">
            {items.map((item) => {
                const Icon = item.kind === 'website' ? Globe : AppWindow;

                return (
                    <li key={item.key} className="flex items-center gap-3 py-3">
                        <Icon
                            className="size-5 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <span className="basis-2/5 truncate text-sm font-semibold text-foreground">
                            {item.name}
                        </span>
                        <span
                            className="h-1.5 min-w-12 flex-1 overflow-hidden rounded-[2px] bg-muted"
                            aria-hidden="true"
                        >
                            <span
                                className={cn(
                                    'block h-full min-w-[3px] rounded-[2px]',
                                    METRIC_FILL_COLORS[tone],
                                )}
                                style={{
                                    width: `${topSeconds > 0 ? (item.seconds / topSeconds) * 100 : 0}%`,
                                }}
                            />
                        </span>
                        <span className="min-w-[7ch] text-right text-sm font-semibold text-foreground tabular-nums">
                            {duration(item.seconds)}
                        </span>
                    </li>
                );
            })}
        </ul>
    );
}
