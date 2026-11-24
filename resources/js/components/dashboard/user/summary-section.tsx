import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import SummaryMetrics from '@/components/dashboard/summary-metrics';
import { useFormat } from '@/lib/format';
import type { DashboardWindow } from '@/types/dashboard';
import type { UserDashboardSummary } from '@/types/user-dashboard';

type PageProps = {
    summary: UserDashboardSummary;
    window: DashboardWindow;
};

export default function SummarySection() {
    const { t } = useTranslation();
    const { duration } = useFormat();
    const { summary, window } = usePage<PageProps>().props;

    return (
        <SummaryMetrics
            trackedSeconds={summary.trackedSeconds}
            manualSeconds={summary.manualSeconds}
            idleSeconds={summary.idleSeconds}
            meetingSeconds={summary.meetingSeconds}
            trackedCaption={
                window.isSingleDay
                    ? t('dashboard.user.weekTotal', {
                          duration: duration(summary.weekSeconds),
                      })
                    : t('dashboard.user.dailyAverage', {
                          duration: duration(summary.dailyAverageSeconds),
                      })
            }
        />
    );
}
