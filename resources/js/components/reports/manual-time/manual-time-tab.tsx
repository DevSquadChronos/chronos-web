import { usePage } from '@inertiajs/react';
import DashboardWidget from '@/components/dashboard-widget';
import EditLogTable from '@/components/reports/manual-time/edit-log-table';
import ManualHoursTable from '@/components/reports/manual-time/manual-hours-table';
import ManualTimeSkeleton from '@/components/reports/manual-time/manual-time-skeleton';
import type { ReportsPageProps } from '@/types/reports';

export default function ManualTimeTab() {
    const { manualTimeSummary, manualEditLog, timezone } =
        usePage<ReportsPageProps>().props;

    return (
        <div className="flex flex-col gap-8">
            <DashboardWidget
                slot="manualTimeSummary"
                fallback={<ManualTimeSkeleton title="Manual hours by person" />}
            >
                {manualTimeSummary === undefined ? null : (
                    <ManualHoursTable summary={manualTimeSummary} />
                )}
            </DashboardWidget>

            <DashboardWidget
                slot="manualEditLog"
                fallback={<ManualTimeSkeleton title="Edit log" />}
            >
                {manualEditLog === undefined ? null : (
                    <EditLogTable log={manualEditLog} timezone={timezone} />
                )}
            </DashboardWidget>
        </div>
    );
}
