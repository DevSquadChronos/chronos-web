import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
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
    const { t } = useTranslation();
    const { manualTimeSummary, manualEditLog, timezone } =
        usePage<ReportsPageProps>().props;

    return (
        <div className="flex flex-col gap-8">
            <DashboardWidget
                slot="manualTimeSummary"
                fallback={
                    <ManualTimeSkeleton
                        title={t('reports.manualTime.hoursByPerson.title')}
                    />
                }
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
                                label={t('reports.manualTime.exportHours')}
                            />
                        }
                    />
                )}
            </DashboardWidget>

            <DashboardWidget
                slot="manualEditLog"
                fallback={
                    <ManualTimeSkeleton
                        title={t('reports.manualTime.editLog.title')}
                    />
                }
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
                                label={t('reports.manualTime.exportLog')}
                            />
                        }
                    />
                )}
            </DashboardWidget>
        </div>
    );
}
