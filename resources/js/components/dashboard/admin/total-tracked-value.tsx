import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import StatValue from '@/components/dashboard/admin/stat-value';
import { formatHoursDecimal, formatHoursShort } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import type { TotalTrackedPayload } from '@/types/admin-dashboard';

type PageProps = {
    totalTracked: TotalTrackedPayload;
};

export default function TotalTrackedValue() {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const { totalTracked } = usePage<PageProps>().props;

    return (
        <StatValue
            value={
                totalTracked.hours === 0
                    ? formatHoursShort(0, locale)
                    : formatHoursDecimal(totalTracked.hours, locale)
            }
            caption={
                totalTracked.contributors === undefined
                    ? undefined
                    : t('dashboard.admin.contributors', {
                          count: totalTracked.contributors,
                      })
            }
        />
    );
}
