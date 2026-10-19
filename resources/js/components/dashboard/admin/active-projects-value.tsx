import { usePage } from '@inertiajs/react';
import StatValue from '@/components/dashboard/admin/stat-value';
import type { ActiveProjectsPayload } from '@/types/admin-dashboard';

type PageProps = {
    activeProjects: ActiveProjectsPayload;
};

export default function ActiveProjectsValue() {
    const { activeProjects } = usePage<PageProps>().props;

    return (
        <StatValue
            value={String(activeProjects.active)}
            caption={`${activeProjects.total} total in org`}
            tone="inverted"
        />
    );
}
