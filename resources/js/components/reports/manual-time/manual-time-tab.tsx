import { usePage } from '@inertiajs/react';
import DashboardWidget from '@/components/dashboard-widget';
import EditLogTable from '@/components/reports/manual-time/edit-log-table';
import ExportLink from '@/components/reports/manual-time/export-link';
import ManualHoursTable from '@/components/reports/manual-time/manual-hours-table';
import ManualTimeSkeleton from '@/components/reports/manual-time/manual-time-skeleton';
import { logExport, summaryExport } from '@/routes/reports/manual-time';
import type { ReportsPageProps } from '@/types/reports';

type Props = {
    readonly organization: string;
    readonly query: Readonly<Record<string, string | string[]>>;
};

export default function ManualTimeTab({ organization, query }: Props) {
    const { manualTimeSummary, manualEditLog, timezone } =
        usePage<ReportsPageProps>().props;

    return (
        <div className="flex flex-col gap-8">
            <DashboardWidget
                slot="manualTimeSummary"
                fallback={<ManualTimeSkeleton title="Manual hours by person" />}
            >
                {manualTimeSummary === undefined ? null : (
                    <ManualHoursTable
                        summary={manualTimeSummary}
                        action={
                            <ExportLink
                                href={summaryExport.url(
                                    { organization },
                                    { query },
                                )}
                                label="Export CSV of manual hours"
                            />
                        }
                    />
                )}
            </DashboardWidget>

            <DashboardWidget
                slot="manualEditLog"
                fallback={<ManualTimeSkeleton title="Edit log" />}
            >
                {manualEditLog === undefined ? null : (
                    <EditLogTable
                        log={manualEditLog}
                        timezone={timezone}
                        action={
                            <ExportLink
                                href={logExport.url(
                                    { organization },
                                    { query },
                                )}
                                label="Export CSV of the edit log"
                            />
                        }
                    />
                )}
            </DashboardWidget>
        </div>
    );
}
