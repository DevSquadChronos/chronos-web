import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import StatValue from '@/components/dashboard/admin/stat-value';
import { useFormat } from '@/lib/format';
import type { ScreenshotsPayload } from '@/types/admin-dashboard';

type PageProps = {
    screenshots: ScreenshotsPayload;
};

export default function ScreenshotsValue() {
    const { t } = useTranslation();
    const { number } = useFormat();
    const { screenshots } = usePage<PageProps>().props;

    return (
        <StatValue
            value={number(screenshots.count)}
            caption={t('dashboard.admin.capturedThisPeriod')}
        />
    );
}
