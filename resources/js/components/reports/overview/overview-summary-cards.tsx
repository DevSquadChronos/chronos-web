import { Activity, Clock, PenLine, TriangleAlert, Video } from 'lucide-react';
import { MetricCard } from '@/components/dashboard/summary-metrics';
import DashboardWidget from '@/components/dashboard-widget';
import { formatHoursMinutes } from '@/lib/dashboard';
import { METRIC_HINTS } from '@/lib/reports';
import type { OverviewReport } from '@/types/reports';

type Props = {
    readonly overview?: Readonly<OverviewReport>;
    readonly caption: string;
};

function Cards({ overview, caption }: Props) {
    const totals = overview?.totals;
    const loading = 'Loading…';

    return (
        <div className="grid grid-cols-1 gap-4 @min-[640px]:grid-cols-2 @min-[1024px]:grid-cols-5">
            <MetricCard
                isFeatured
                label="Tracked"
                icon={Clock}
                value={totals ? formatHoursMinutes(totals.trackedSeconds) : '—'}
                meta={totals ? caption : loading}
            />
            <MetricCard
                label="Activity"
                hint={METRIC_HINTS.activity}
                icon={Activity}
                value={
                    totals?.activityPercent == null
                        ? '—'
                        : `${totals.activityPercent}%`
                }
                meta={
                    totals
                        ? `Idle ${totals.idlePercent}% of tracked time`
                        : loading
                }
            />
            <MetricCard
                label="Meeting time"
                hint={METRIC_HINTS.meeting}
                icon={Video}
                value={totals ? formatHoursMinutes(totals.meetingSeconds) : '—'}
                meta={
                    totals
                        ? `${totals.meetingPercent}% of tracked time`
                        : loading
                }
            />
            <MetricCard
                label="Manual time"
                hint={METRIC_HINTS.manual}
                icon={PenLine}
                value={totals ? `${totals.manualPercent}%` : '—'}
                meta={
                    totals
                        ? `${formatHoursMinutes(totals.manualSeconds)} added by hand`
                        : loading
                }
            />
            <MetricCard
                label="Off expected hours"
                hint={METRIC_HINTS.offExpected}
                icon={TriangleAlert}
                value={
                    totals ? String(totals.belowCount + totals.aboveCount) : '—'
                }
                meta={
                    totals
                        ? `${totals.belowCount} below · ${totals.aboveCount} above expected`
                        : loading
                }
            />
        </div>
    );
}

export default function OverviewSummaryCards({ overview, caption }: Props) {
    return (
        <DashboardWidget slot="overview" fallback={<Cards caption={caption} />}>
            <Cards overview={overview} caption={caption} />
        </DashboardWidget>
    );
}
