import { usePage } from '@inertiajs/react';
import SummaryMetrics from '@/components/dashboard/summary-metrics';
import { formatDashboardDuration } from '@/lib/dashboard';
import type { DashboardWindow } from '@/types/dashboard';
import type { UserDashboardSummary } from '@/types/user-dashboard';

type PageProps = {
    summary: UserDashboardSummary;
    window: DashboardWindow;
};

export default function SummarySection() {
    const { summary, window } = usePage<PageProps>().props;

    return (
        <SummaryMetrics
            trackedSeconds={summary.trackedSeconds}
            manualSeconds={summary.manualSeconds}
            idleSeconds={summary.idleSeconds}
            meetingSeconds={summary.meetingSeconds}
            trackedCaption={
                window.isSingleDay
                    ? `${formatDashboardDuration(summary.weekSeconds)} this week`
                    : `Daily average ${formatDashboardDuration(summary.dailyAverageSeconds)}`
            }
        />
    );
}
