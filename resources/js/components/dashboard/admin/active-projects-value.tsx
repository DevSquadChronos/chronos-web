import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import StatValue from '@/components/dashboard/admin/stat-value';
import { useFormat } from '@/lib/format';
import type { ActiveProjectsPayload } from '@/types/admin-dashboard';

type PageProps = {
    activeProjects: ActiveProjectsPayload;
};

export default function ActiveProjectsValue() {
    const { t } = useTranslation();
    const { number } = useFormat();
    const { activeProjects } = usePage<PageProps>().props;

    return (
        <StatValue
            value={number(activeProjects.active)}
            caption={t('{{total}} total in org', {
                total: number(activeProjects.total),
            })}
            tone="inverted"
        />
    );
}
