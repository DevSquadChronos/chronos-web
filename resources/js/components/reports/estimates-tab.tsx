import { router } from '@inertiajs/react';
import { ChartColumn, Download, ListChecks, Table2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import EstimatesChart from '@/components/reports/estimates-chart';
import type { EstimatesChartView } from '@/components/reports/estimates-chart';
import EstimatesTable, {
    GROUP_LABEL_KEYS,
    GROUP_NOUN_KEYS,
} from '@/components/reports/estimates-table';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { SECTION_CARD_CLASSES } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { formatPercentage } from '@/lib/reports';
import { cn } from '@/lib/utils';
import type { EstimateGroup, EstimatesReport } from '@/types/reports';

const GROUP_OPTIONS: readonly EstimateGroup[] = ['sprint', 'epic', 'task'];

/** Plural nouns for the section heading, which the stylesheet capitalizes. */
const GROUP_PLURAL_KEYS: Readonly<Record<EstimateGroup, string>> = {
    sprint: 'sprints',
    epic: 'epics',
    task: 'tasks',
};

/** Counted group names, pluralized by the count passed to `t`. */
const GROUP_COUNT_KEYS: Readonly<Record<EstimateGroup, string>> = {
    sprint: '{{count}} sprints',
    epic: '{{count}} epics',
    task: '{{count}} tasks',
};

const GROUP_TRIGGER_CLASSES =
    'h-8 flex-none rounded-lg px-3.5 py-0 text-[13px]/[18px] font-medium text-muted-foreground hover:bg-transparent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none data-[state=active]:bg-segment data-[state=active]:font-semibold data-[state=active]:text-white data-[state=active]:hover:text-white dark:data-[state=active]:bg-segment dark:data-[state=active]:text-white';

function isEstimateGroup(value: string): value is EstimateGroup {
    return (GROUP_OPTIONS as readonly string[]).includes(value);
}

type Props = {
    readonly estimates: EstimatesReport | null;
    readonly periodLabel: string;
    readonly exportUrl: string;
    readonly queueExportUrl: string;
    readonly exportQuery: Record<string, string | string[]>;
    readonly exportLimit: number;
    readonly onGroupChange: (group: EstimateGroup) => void;
};

export default function EstimatesTab({
    estimates,
    periodLabel,
    exportUrl,
    queueExportUrl,
    exportQuery,
    exportLimit,
    onGroupChange,
}: Props) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const [isQueueingExport, setIsQueueingExport] = useState(false);
    const [chartView, setChartView] = useState<EstimatesChartView>('chart');
    const isChartTable = chartView === 'table';
    const ChartToggleIcon = isChartTable ? ChartColumn : Table2;

    if (estimates === null) {
        return (
            <div className="flex flex-col gap-4">
                <Skeleton className="h-72 rounded-2xl" />
                <Skeleton className="h-96 rounded-2xl" />
            </div>
        );
    }

    const { group, rows, total, unpointedCount } = estimates;
    const summary = [
        t(GROUP_COUNT_KEYS[group], { count: rows.length }),
        t('{{count}} tasks closed', { count: total.taskCount }),
        periodLabel,
        ...(unpointedCount > 0
            ? [t('{{count}} tasks without points', { count: unpointedCount })]
            : []),
    ].join(' · ');

    return (
        <div className="flex flex-col gap-8">
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div className="flex min-w-0 flex-col gap-0.5">
                    <h2 className="text-xl/tight font-extrabold tracking-[-0.025em] text-foreground">
                        {t('Estimated vs. tracked')}
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'Jira story points at 1 point = 2h, against the time tracked on those tasks. On plan = within 15% of the estimate. Overall {{percent}} of estimate.',
                            {
                                percent: formatPercentage(
                                    total.percentOfEstimate,
                                    locale,
                                ),
                            },
                        )}
                    </p>
                </div>
                <Tabs
                    value={group}
                    onValueChange={(value) => {
                        if (isEstimateGroup(value)) {
                            onGroupChange(value);
                        }
                    }}
                >
                    <TabsList
                        aria-label={t('Group by')}
                        className="h-10 gap-1 rounded-xl border border-border bg-card p-1"
                    >
                        {GROUP_OPTIONS.map((option) => (
                            <TabsTrigger
                                key={option}
                                value={option}
                                className={GROUP_TRIGGER_CLASSES}
                            >
                                {t(GROUP_LABEL_KEYS[option])}
                            </TabsTrigger>
                        ))}
                    </TabsList>
                </Tabs>
            </div>

            {rows.length === 0 ? (
                <SectionEmptyState
                    icon={ListChecks}
                    tone="no-results"
                    title={t('No estimated tasks closed in this period')}
                    body={t(
                        'Tasks show up here once they are closed in Jira with story points and synced.',
                    )}
                />
            ) : (
                <>
                    <section
                        className={cn(
                            SECTION_CARD_CLASSES,
                            'flex flex-col gap-4',
                        )}
                    >
                        <div className="flex items-start justify-between gap-4">
                            <div className="flex flex-col gap-0.5">
                                <h3 className="text-base font-bold text-foreground">
                                    {t('By {{group}}', {
                                        group: t(GROUP_NOUN_KEYS[group]),
                                    })}
                                </h3>
                                <p className="text-xs text-muted-foreground">
                                    {t(
                                        'Bar = tracked · tick = estimate · bars past their estimate turn pink',
                                    )}
                                </p>
                            </div>
                            <button
                                type="button"
                                aria-pressed={isChartTable}
                                aria-label={
                                    isChartTable
                                        ? t('Show as chart')
                                        : t('Show as table')
                                }
                                onClick={() =>
                                    setChartView(
                                        isChartTable ? 'chart' : 'table',
                                    )
                                }
                                className="flex size-[30px] shrink-0 items-center justify-center rounded-full text-body transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <ChartToggleIcon
                                    className="size-4"
                                    aria-hidden="true"
                                />
                            </button>
                        </div>
                        <EstimatesChart
                            group={group}
                            rows={rows}
                            view={chartView}
                        />
                    </section>

                    <section className="flex flex-col gap-3">
                        <div className="flex flex-wrap items-end justify-between gap-4">
                            <div className="flex min-w-0 flex-col gap-0.5">
                                <h2 className="text-xl/tight font-extrabold tracking-[-0.025em] text-foreground capitalize">
                                    {t(GROUP_PLURAL_KEYS[group])}
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {summary}
                                </p>
                            </div>
                            {total.taskCount > exportLimit ? (
                                <Button
                                    variant="outline-neutral"
                                    size="sm"
                                    disabled={isQueueingExport}
                                    onClick={() =>
                                        router.post(
                                            queueExportUrl,
                                            exportQuery,
                                            {
                                                preserveScroll: true,
                                                preserveState: true,
                                                onStart: () =>
                                                    setIsQueueingExport(true),
                                                onFinish: () =>
                                                    setIsQueueingExport(false),
                                            },
                                        )
                                    }
                                >
                                    <Download aria-hidden="true" />
                                    {t('Export CSV')}
                                </Button>
                            ) : (
                                <Button
                                    variant="outline-neutral"
                                    size="sm"
                                    asChild
                                >
                                    <a href={exportUrl} download>
                                        <Download aria-hidden="true" />
                                        {t('Export CSV')}
                                    </a>
                                </Button>
                            )}
                        </div>
                        <EstimatesTable
                            group={group}
                            rows={rows}
                            total={total}
                        />
                    </section>
                </>
            )}
        </div>
    );
}
