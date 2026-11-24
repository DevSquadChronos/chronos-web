import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import StatValue from '@/components/dashboard/admin/stat-value';
import { useFormat } from '@/lib/format';
import type { TeamMembersPayload } from '@/types/admin-dashboard';

type PageProps = {
    teamMembers: TeamMembersPayload;
};

export default function TeamMembersValue() {
    const { t } = useTranslation();
    const { number } = useFormat();
    const { teamMembers } = usePage<PageProps>().props;

    return (
        <StatValue
            value={number(teamMembers.count)}
            caption={t('dashboard.admin.onlineNow', {
                online: number(teamMembers.online),
            })}
        />
    );
}
