import { usePage } from '@inertiajs/react';
import DashboardWidget from '@/components/dashboard-widget';
import ManualHoursTable from '@/components/reports/manual-time/manual-hours-table';
import ManualTimeSkeleton from '@/components/reports/manual-time/manual-time-skeleton';
import type { ReportsPageProps } from '@/types/reports';

export default function ManualTimeTab() {
    const { manualTimeSummary } = usePage<ReportsPageProps>().props;

    return (
        <div className="flex flex-col gap-8">
            <DashboardWidget
                slot="manualTimeSummary"
                fallback={<ManualTimeSkeleton />}
            >
                {manualTimeSummary === undefined ? null : (
                    <ManualHoursTable summary={manualTimeSummary} />
                )}
            </DashboardWidget>
        </div>
    );
}
