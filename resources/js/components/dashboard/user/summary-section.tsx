import { usePage } from '@inertiajs/react';
import SummaryMetrics from '@/components/dashboard/summary-metrics';
import { formatDashboardDuration } from '@/lib/dashboard';
import type { UserDashboardSummary } from '@/types/user-dashboard';

type PageProps = {
    summary: UserDashboardSummary;
};

export default function SummarySection() {
    const { summary } = usePage<PageProps>().props;

    return (
        <SummaryMetrics
            trackedSeconds={summary.trackedSeconds}
            manualSeconds={summary.manualSeconds}
            idleSeconds={summary.idleSeconds}
            trackedCaption={`${formatDashboardDuration(summary.weekSeconds)} this week · ${formatDashboardDuration(summary.monthSeconds)} this month`}
            trackedLinkText="Compare with peers"
            productiveLinkText="Websites & apps"
        />
    );
}
