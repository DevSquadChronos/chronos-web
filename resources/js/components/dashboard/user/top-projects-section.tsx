import { usePage } from '@inertiajs/react';
import { Clock } from 'lucide-react';
import ProjectDonut from '@/components/dashboard/user/project-donut';
import SectionEmptyState from '@/components/dashboard/user/section-empty-state';
import type { UserDashboardTopProjects } from '@/types/user-dashboard';

type PageProps = {
    topProjects: UserDashboardTopProjects;
};

export default function TopProjectsSection() {
    const { topProjects } = usePage<PageProps>().props;

    if (topProjects.slices.length === 0) {
        return (
            <SectionEmptyState
                icon={Clock}
                title="No tracked time in this period"
            />
        );
    }

    return (
        <ProjectDonut
            slices={topProjects.slices}
            totalSeconds={topProjects.totalSeconds}
        />
    );
}
