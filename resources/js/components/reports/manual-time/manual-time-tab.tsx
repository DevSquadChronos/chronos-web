import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import DashboardWidget from '@/components/dashboard-widget';
import ExportCsvButton from '@/components/export-csv-button';
import EditLogTable from '@/components/reports/manual-time/edit-log-table';
import ManualHoursTable from '@/components/reports/manual-time/manual-hours-table';
import ManualTimeSkeleton from '@/components/reports/manual-time/manual-time-skeleton';
import { logExport, summaryExport } from '@/routes/reports/manual-time';
import type { ReportsPageProps } from '@/types/reports';

type Props = {
    readonly organization: string;
    readonly query: Readonly<Record<string, string | string[]>>;
};

export default function ManualTimeTab({ organization, query }: Props) {
    const { t } = useTranslation();
    const { manualTimeSummary, manualEditLog, timezone } =
        usePage<ReportsPageProps>().props;

    return (
        <div className="flex flex-col gap-8">
            <DashboardWidget
                slot="manualTimeSummary"
                fallback={
                    <ManualTimeSkeleton title={t('Manual hours by person')} />
                }
            >
                {manualTimeSummary === undefined ? null : (
                    <ManualHoursTable
                        summary={manualTimeSummary}
                        action={
                            <ExportCsvButton
                                href={summaryExport.url(
                                    { organization },
                                    { query },
                                )}
                                ariaLabel={t('Export CSV of manual hours')}
                            />
                        }
                    />
                )}
            </DashboardWidget>

            <DashboardWidget
                slot="manualEditLog"
                fallback={<ManualTimeSkeleton title={t('Edit log')} />}
            >
                {manualEditLog === undefined ? null : (
                    <EditLogTable
                        log={manualEditLog}
                        timezone={timezone}
                        action={
                            <ExportCsvButton
                                href={logExport.url(
                                    { organization },
                                    { query },
                                )}
                                ariaLabel={t('Export CSV of the edit log')}
                            />
                        }
                    />
                )}
            </DashboardWidget>
        </div>
    );
}
