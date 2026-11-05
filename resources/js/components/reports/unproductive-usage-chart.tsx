import { AppWindow, Globe, MonitorSmartphone, Unplug } from 'lucide-react';
import { METRIC_FILL_COLORS } from '@/components/dashboard/metric-bar';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import { formatDashboardDuration } from '@/lib/dashboard';
import type { AppsMeetingsReport } from '@/types/reports';

type Props = {
    readonly usage: Readonly<AppsMeetingsReport['usage']>;
    readonly peopleCount: number;
    readonly rangeLabel: string;
};

export default function UnproductiveUsageChart({
    usage,
    peopleCount,
    rangeLabel,
}: Props) {
    const topSeconds = usage.items[0]?.seconds ?? 0;

    return (
        <section className="flex flex-col gap-3">
            <div className="flex flex-col gap-0.5">
                <h2 className="text-base/6 font-bold text-foreground">
                    Unproductive apps & sites
                </h2>
                <p className="text-[13px]/[18px] font-medium text-muted-foreground">
                    Top 5 across {peopleCount}{' '}
                    {peopleCount === 1 ? 'person' : 'people'} · {rangeLabel}
                </p>
            </div>

            <div className="flex min-h-48 flex-col rounded-2xl border border-border bg-card p-6">
                {!usage.available ? (
                    <SectionEmptyState
                        icon={Unplug}
                        tone="no-results"
                        framed={false}
                        title="Not connected yet"
                        body="App and site usage is not recorded yet. It will appear here once it is."
                    />
                ) : null}

                {usage.available && usage.items.length === 0 ? (
                    <SectionEmptyState
                        icon={MonitorSmartphone}
                        tone="no-results"
                        framed={false}
                        title="No unproductive usage"
                        body="Nothing classified as unproductive was used in this period."
                    />
                ) : null}

                {usage.items.length > 0 ? (
                    <ul className="flex flex-col">
                        {usage.items.map((item) => {
                            const Icon =
                                item.kind === 'website' ? Globe : AppWindow;

                            return (
                                <li
                                    key={item.key}
                                    className="flex items-center gap-3 py-3"
                                >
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
                                            className={`block h-full min-w-[3px] rounded-[2px] ${METRIC_FILL_COLORS.danger}`}
                                            style={{
                                                width: `${topSeconds > 0 ? (item.seconds / topSeconds) * 100 : 0}%`,
                                            }}
                                        />
                                    </span>
                                    <span className="min-w-[7ch] text-right text-sm font-semibold text-foreground tabular-nums">
                                        {formatDashboardDuration(item.seconds)}
                                    </span>
                                </li>
                            );
                        })}
                    </ul>
                ) : null}
            </div>
        </section>
    );
}
