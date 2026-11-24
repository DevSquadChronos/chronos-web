import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import StatValue from '@/components/dashboard/admin/stat-value';
import { formatHoursDecimal, formatHoursShort } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import type { DailyAveragePayload } from '@/types/admin-dashboard';

type PageProps = {
    dailyAverage: DailyAveragePayload;
};

export default function DailyAverageValue() {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const { dailyAverage } = usePage<PageProps>().props;

    return (
        <StatValue
            value={
                dailyAverage.hours === 0
                    ? formatHoursShort(0, locale)
                    : formatHoursDecimal(dailyAverage.hours, locale)
            }
            caption={t('dashboard.admin.acrossActiveDays')}
        />
    );
}
