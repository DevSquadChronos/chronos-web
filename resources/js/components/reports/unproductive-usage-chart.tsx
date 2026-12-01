import {
    AppWindow,
    ChevronDown,
    ChevronUp,
    Globe,
    MonitorSmartphone,
    Unplug,
} from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { METRIC_FILL_COLORS } from '@/components/dashboard/metric-bar';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import { Button } from '@/components/ui/button';
import { formatDashboardDuration } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import type { AppsMeetingsReport } from '@/types/reports';

const COLLAPSED_COUNT = 5;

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
    const { t } = useTranslation();
    const { locale } = useFormat();
    const [expanded, setExpanded] = useState(false);
    const topSeconds = usage.items[0]?.seconds ?? 0;
    const hasMore = usage.items.length > COLLAPSED_COUNT;
    const visibleItems = expanded
        ? usage.items
        : usage.items.slice(0, COLLAPSED_COUNT);

    return (
        <section className="flex flex-col gap-3">
            <div className="flex flex-col gap-0.5">
                <h2 className="text-base/6 font-bold text-foreground">
                    {t('Unproductive apps & sites')}
                </h2>
                <p className="text-[13px]/[18px] font-medium text-muted-foreground">
                    {t('{{scope}} across {{count}} people · {{range}}', {
                        scope: expanded
                            ? t('All {{count}}', {
                                  count: usage.items.length,
                              })
                            : t('Top {{count}}', {
                                  count: COLLAPSED_COUNT,
                              }),
                        count: peopleCount,
                        range: rangeLabel,
                    })}
                </p>
            </div>

            <div className="flex min-h-48 flex-col rounded-2xl border border-border bg-card p-6">
                {!usage.available ? (
                    <SectionEmptyState
                        icon={Unplug}
                        tone="no-results"
                        framed={false}
                        title={t('Not connected yet')}
                        body={t(
                            'App and site usage is not recorded yet. It will appear here once it is.',
                        )}
                    />
                ) : null}

                {usage.available && usage.items.length === 0 ? (
                    <SectionEmptyState
                        icon={MonitorSmartphone}
                        tone="no-results"
                        framed={false}
                        title={t('No unproductive usage')}
                        body={t(
                            'Nothing classified as unproductive was used in this period.',
                        )}
                    />
                ) : null}

                {usage.items.length > 0 ? (
                    <ul className="flex flex-col">
                        {visibleItems.map((item) => {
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
                                        {formatDashboardDuration(
                                            item.seconds,
                                            locale,
                                        )}
                                    </span>
                                </li>
                            );
                        })}
                    </ul>
                ) : null}

                {hasMore ? (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="mt-2 self-center"
                        aria-expanded={expanded}
                        onClick={() => setExpanded((current) => !current)}
                    >
                        {expanded
                            ? t('View less')
                            : t('View more ({{count}})', {
                                  count: usage.items.length - COLLAPSED_COUNT,
                              })}
                        {expanded ? (
                            <ChevronUp aria-hidden="true" />
                        ) : (
                            <ChevronDown aria-hidden="true" />
                        )}
                    </Button>
                ) : null}
            </div>
        </section>
    );
}
