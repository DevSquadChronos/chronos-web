import { usePage } from '@inertiajs/react';
import MetricBar from '@/components/dashboard/metric-bar';
import SummaryMetrics from '@/components/dashboard/summary-metrics';
import { formatDashboardDuration } from '@/lib/dashboard';
import type { TeamDashboardSummary } from '@/types/dashboard';

type PageProps = {
    summary: TeamDashboardSummary;
};

function trackedCaption({
    trackedSeconds,
    peopleCount,
}: Readonly<TeamDashboardSummary>): string {
    if (peopleCount === 0) {
        return 'No one selected';
    }

    const people = peopleCount === 1 ? 'person' : 'people';

    return `${peopleCount} ${people} · ${formatDashboardDuration(trackedSeconds / peopleCount)} per person`;
}

export default function TeamSummarySection() {
    const { summary } = usePage<PageProps>().props;

    return (
        <SummaryMetrics
            trackedSeconds={summary.trackedSeconds}
            manualSeconds={summary.manualSeconds}
            idleSeconds={summary.idleSeconds}
            trackedCaption={trackedCaption(summary)}
            trackedLinkText="Hours tracked report"
            productiveLinkText="Websites & apps"
        >
            <MetricBar
                label="Working now"
                info="People tracking time right now"
                seconds={summary.workingNowCount}
                totalSeconds={summary.peopleCount}
                valueLabel={`${summary.workingNowCount} of ${summary.peopleCount}`}
                tone="success"
            />
        </SummaryMetrics>
    );
}
