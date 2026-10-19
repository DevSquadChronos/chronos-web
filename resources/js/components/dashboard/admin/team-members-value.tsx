import { usePage } from '@inertiajs/react';
import StatValue from '@/components/dashboard/admin/stat-value';
import type { TeamMembersPayload } from '@/types/admin-dashboard';

type PageProps = {
    teamMembers: TeamMembersPayload;
};

export default function TeamMembersValue() {
    const { teamMembers } = usePage<PageProps>().props;

    return (
        <StatValue
            value={String(teamMembers.count)}
            caption={`${teamMembers.online} online now`}
        />
    );
}
