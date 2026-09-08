import { usePage } from '@inertiajs/react';
import StatValue from '@/components/dashboard/stat-value';
import type { ActiveProjectsPayload } from '@/types/dashboard';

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
