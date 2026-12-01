import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import StatValue from '@/components/dashboard/admin/stat-value';
import { formatHoursDecimal, formatHoursShort } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import type { IdleTimePayload } from '@/types/admin-dashboard';

type PageProps = {
    idleTime: IdleTimePayload;
};

export default function IdleTimeValue() {
    const { t } = useTranslation();
    const { locale, number } = useFormat();
    const { idleTime } = usePage<PageProps>().props;

    return (
        <StatValue
            value={
                idleTime.hours === 0
                    ? formatHoursShort(0, locale)
                    : formatHoursDecimal(idleTime.hours, locale)
            }
            caption={t('{{percent}}% of tracked time', {
                percent: number(idleTime.percentage),
            })}
        />
    );
}
