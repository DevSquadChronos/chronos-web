import { usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import DashboardWidget from '@/components/dashboard-widget';
import BaselineSkeleton from '@/components/reports/activity-baseline/baseline-skeleton';
import BaselineTable from '@/components/reports/activity-baseline/baseline-table';
import DailyActivityChart from '@/components/reports/activity-baseline/daily-activity-chart';
import ExportCsvLink from '@/components/reports/activity-baseline/export-csv-link';
import FlaggedPeriodsTable from '@/components/reports/activity-baseline/flagged-periods-table';
import { formatDateRange } from '@/lib/calendar';
import { useFormat } from '@/lib/format';
import { exportMethod as baselineExport } from '@/routes/reports/activity-baseline';
import { exportMethod as flaggedPeriodsExport } from '@/routes/reports/activity-baseline/flagged-periods';
import type { DashboardWindow } from '@/types/dashboard';
import type { BaselineRow, ReportPersonOptionGroups } from '@/types/reports';

type PageProps = {
    baseline?: BaselineRow[];
    personOptions: ReportPersonOptionGroups;
    window: DashboardWindow;
};

function BaselineContent({ organization, query }: Props) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const {
        baseline = [],
        personOptions,
        window: reportWindow,
    } = usePage<PageProps>().props;
    const periodLabel = formatDateRange(
        reportWindow.startDate,
        reportWindow.endDate,
        false,
        locale,
    );
    const [selectedId, setSelectedId] = useState<number | null>(null);

    const roles = useMemo(
        () =>
            Object.fromEntries(
                [...personOptions.active, ...personOptions.deactivated].map(
                    (option) => [Number(option.value), option.role],
                ),
            ),
        [personOptions],
    );

    const selected =
        baseline.find((row) => row.userId === selectedId) ?? baseline[0];

    if (selected === undefined) {
        return (
            <p className="rounded-2xl border border-dashed border-border px-6 py-12 text-center text-sm font-medium text-muted-foreground">
                {t('No activity for these filters.')}
            </p>
        );
    }

    return (
        <div className="flex flex-col gap-3">
            <div className="flex flex-col items-start gap-3">
                <div className="flex min-w-0 flex-col gap-0.5">
                    <h2 className="text-base/6 font-bold text-foreground">
                        {t('Activity vs. personal baseline')}
                    </h2>
                    <p className="max-w-3xl text-[13px]/[18px] font-medium text-muted-foreground">
                        {t(
                            "Each person's average activity this period against their own usual level (the 8 weeks before the period). Vs. usual is the gap: 62% against a usual 70% shows as 8% below usual. Select a person to see their days.",
                        )}
                    </p>
                </div>
                <ExportCsvLink
                    href={baselineExport.url({ organization }, { query })}
                />
            </div>
            <div className="@container">
                <div className="grid items-start gap-4 @min-[1024px]:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)]">
                    <BaselineTable
                        rows={baseline}
                        roles={roles}
                        selectedId={selected.userId}
                        onSelect={setSelectedId}
                    />
                    <DailyActivityChart
                        row={selected}
                        periodLabel={periodLabel}
                    />
                </div>
            </div>
            <FlaggedPeriodsTable
                row={selected}
                periodLabel={periodLabel}
                organization={organization}
                exportHref={flaggedPeriodsExport.url(
                    { organization },
                    {
                        query: {
                            ...query,
                            person: [String(selected.userId)],
                        },
                    },
                )}
            />
        </div>
    );
}

type Props = {
    readonly organization: string;
    readonly query: Readonly<Record<string, string | string[]>>;
};

export default function ActivityBaselineTab({ organization, query }: Props) {
    return (
        <DashboardWidget slot="baseline" fallback={<BaselineSkeleton />}>
            <BaselineContent organization={organization} query={query} />
        </DashboardWidget>
    );
}
