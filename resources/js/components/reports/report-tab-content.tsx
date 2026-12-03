import { Users } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import ActivityBaselineTab from '@/components/reports/activity-baseline/activity-baseline-tab';
import AppsMeetingsTab from '@/components/reports/apps-meetings-tab';
import EstimatesTab from '@/components/reports/estimates-tab';
import ManualTimeTab from '@/components/reports/manual-time/manual-time-tab';
import OverviewTab from '@/components/reports/overview/overview-tab';
import PaidTimeOffTab from '@/components/reports/paid-time-off/paid-time-off-tab';
import SuspiciousActivityTab from '@/components/reports/suspicious-activity/suspicious-activity-tab';
import TodayTab from '@/components/reports/today/today-tab';
import { Button } from '@/components/ui/button';
import { formatDateRange } from '@/lib/calendar';
import { useFormat } from '@/lib/format';
import { TODAY_TAB } from '@/lib/reports';
import { exportMethod as estimatesExport } from '@/routes/reports/estimates';
import { queue as queueEstimatesExport } from '@/routes/reports/estimates/export';
import type { DashboardWindow } from '@/types/dashboard';
import type { ProjectOption } from '@/types/projects';
import type {
    EstimateGroup,
    EstimatesReport,
    ReportFilters,
    TeamOption,
} from '@/types/reports';

type Props = {
    readonly tab: string;
    readonly activeTabLabel: string;
    readonly hasPeople: boolean;
    readonly organization: string;
    readonly query: Readonly<Record<string, string | string[]>>;
    readonly window: Readonly<DashboardWindow>;
    readonly timezone: string;
    readonly filters: Readonly<ReportFilters>;
    readonly teamOptions: readonly TeamOption[];
    readonly projectOptions: readonly ProjectOption[];
    readonly estimates: EstimatesReport | null;
    readonly estimatesExportLimit: number;
    readonly onEstimateGroupChange: (group: EstimateGroup) => void;
    readonly onClearFilters: () => void;
};

export default function ReportTabContent({
    tab,
    activeTabLabel,
    hasPeople,
    organization,
    query,
    window,
    timezone,
    filters,
    teamOptions,
    projectOptions,
    estimates,
    estimatesExportLimit,
    onEstimateGroupChange,
    onClearFilters,
}: Props) {
    const { t } = useTranslation();
    const { locale } = useFormat();

    if (tab === TODAY_TAB) {
        return <TodayTab timezone={timezone} />;
    }

    if (!hasPeople) {
        return (
            <SectionEmptyState
                icon={Users}
                tone="no-results"
                title={t('No one matches these filters')}
                body={t('Change the team, person or project to see data.')}
                action={
                    <Button
                        variant="outline-neutral"
                        size="sm"
                        onClick={onClearFilters}
                    >
                        {t('Clear filters')}
                    </Button>
                }
            />
        );
    }

    switch (tab) {
        case 'overview':
            return (
                <OverviewTab
                    organization={organization}
                    query={query}
                    window={window}
                    filters={filters}
                    teamOptions={teamOptions}
                    projectOptions={projectOptions}
                />
            );
        case 'activity-baseline':
            return (
                <ActivityBaselineTab
                    organization={organization}
                    query={query}
                />
            );
        case 'manual-time':
            return <ManualTimeTab organization={organization} query={query} />;
        case 'paid-time-off':
            return <PaidTimeOffTab />;
        case 'estimates':
            return (
                <EstimatesTab
                    estimates={estimates}
                    periodLabel={formatDateRange(
                        window.startDate,
                        window.endDate,
                        true,
                        locale,
                    )}
                    exportUrl={estimatesExport.url({ organization }, { query })}
                    queueExportUrl={queueEstimatesExport.url({ organization })}
                    exportQuery={query}
                    exportLimit={estimatesExportLimit}
                    onGroupChange={onEstimateGroupChange}
                />
            );
        case 'apps-meetings':
            return (
                <AppsMeetingsTab
                    organization={organization}
                    window={window}
                    query={query}
                />
            );
        case 'suspicious-activity':
            return <SuspiciousActivityTab />;
        default:
            return (
                <div className="rounded-2xl border border-dashed border-border px-6 py-12 text-center text-sm font-medium text-muted-foreground">
                    {t('{{tab}} data will appear here.', {
                        tab: activeTabLabel,
                    })}
                </div>
            );
    }
}
