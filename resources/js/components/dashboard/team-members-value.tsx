import { usePage } from '@inertiajs/react';
import StatValue from '@/components/dashboard/stat-value';
import type { TeamMembersPayload } from '@/types/dashboard';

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
