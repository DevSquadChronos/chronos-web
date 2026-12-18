import { usePage } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import DashboardWidget from '@/components/dashboard-widget';
import SuspiciousActivityChart from '@/components/reports/suspicious-activity/suspicious-activity-chart';
import SuspiciousActivityPeopleTable from '@/components/reports/suspicious-activity/suspicious-activity-people-table';
import SuspiciousActivitySkeleton from '@/components/reports/suspicious-activity/suspicious-activity-skeleton';
import SuspiciousActivitySummary from '@/components/reports/suspicious-activity/suspicious-activity-summary';
import type {
    ReportsPageProps,
    SuspiciousActivityReport,
} from '@/types/reports';

function SuspiciousActivityContent({
    report,
}: {
    readonly report: SuspiciousActivityReport;
}) {
    const { t } = useTranslation();

    if (report.totalEvents === 0) {
        return (
            <SectionEmptyState
                icon={ShieldCheck}
                title={t('No suspicious activity')}
                body={t(
                    'Nothing suspicious was detected for these people in this period.',
                )}
            />
        );
    }

    return (
        <div className="flex flex-col gap-8">
            <SuspiciousActivitySummary report={report} />
            <SuspiciousActivityChart report={report} />
            <SuspiciousActivityPeopleTable report={report} />
        </div>
    );
}

export default function SuspiciousActivityTab() {
    const { suspiciousActivity } = usePage<ReportsPageProps>().props;

    return (
        <DashboardWidget
            slot="suspiciousActivity"
            fallback={<SuspiciousActivitySkeleton />}
        >
            {suspiciousActivity === undefined ? null : (
                <SuspiciousActivityContent report={suspiciousActivity} />
            )}
        </DashboardWidget>
    );
}
