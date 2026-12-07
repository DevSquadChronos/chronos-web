import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import DashboardWidget from '@/components/dashboard-widget';
import ManualTimeSkeleton from '@/components/reports/manual-time/manual-time-skeleton';
import PaidTimeOffTable from '@/components/reports/paid-time-off/paid-time-off-table';
import type { ReportsPageProps } from '@/types/reports';

export default function PaidTimeOffTab() {
    const { t } = useTranslation();
    const { paidTimeOff } = usePage<ReportsPageProps>().props;

    return (
        <DashboardWidget
            slot="paidTimeOff"
            fallback={<ManualTimeSkeleton title={t('Paid time off')} />}
        >
            {paidTimeOff === undefined ? null : (
                <PaidTimeOffTable report={paidTimeOff} />
            )}
        </DashboardWidget>
    );
}
