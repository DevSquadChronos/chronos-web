import { AppWindow, Globe, MonitorSmartphone } from 'lucide-react';
import { METRIC_FILL_COLORS } from '@/components/dashboard/user/metric-bar';
import type { MetricTone } from '@/components/dashboard/user/metric-bar';
import SectionEmptyState from '@/components/dashboard/user/section-empty-state';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    SECTION_CARD_CLASSES,
    formatDashboardDuration,
} from '@/lib/user-dashboard';
import { cn } from '@/lib/utils';
import type { UserDashboardUsageItem } from '@/types/user-dashboard';

type Props = {
    readonly title: string;
    readonly items: readonly UserDashboardUsageItem[];
    readonly tone?: MetricTone;
    readonly emptyTitle: string;
    readonly emptyBody: string;
};

export default function UsageListSection({
    title,
    items,
    tone = 'brand',
    emptyTitle,
    emptyBody,
}: Props) {
    const topSeconds = items[0]?.seconds ?? 0;

    return (
        <Card className={SECTION_CARD_CLASSES}>
            <CardHeader className="px-0 pb-3">
                <CardTitle className="text-base font-semibold">
                    {title}
                </CardTitle>
            </CardHeader>

            <CardContent className="flex flex-1 flex-col px-0">
                {items.length === 0 ? (
                    <SectionEmptyState
                        icon={MonitorSmartphone}
                        title={emptyTitle}
                        body={emptyBody}
                    />
                ) : (
                    <ul className="flex flex-col">
                        {items.map((item) => {
                            const Icon =
                                item.kind === 'website' ? Globe : AppWindow;

                            return (
                                <li
                                    key={item.key}
                                    className="grid h-11 grid-cols-[20px_minmax(120px,1fr)_minmax(0,1.4fr)_64px] items-center gap-3 text-sm"
                                >
                                    <Icon className="size-4 text-slate-400 dark:text-slate-500" />
                                    <span className="truncate text-slate-700 dark:text-slate-300">
                                        {item.name}
                                    </span>
                                    <span
                                        className="h-1.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700"
                                        aria-hidden="true"
                                    >
                                        <span
                                            className={cn(
                                                'block h-full rounded-full',
                                                METRIC_FILL_COLORS[tone],
                                            )}
                                            style={{
                                                width: `${topSeconds > 0 ? (item.seconds / topSeconds) * 100 : 0}%`,
                                            }}
                                        />
                                    </span>
                                    <span className="text-right font-semibold tabular-nums">
                                        {formatDashboardDuration(item.seconds)}
                                    </span>
                                </li>
                            );
                        })}
                    </ul>
                )}
            </CardContent>
        </Card>
    );
}
