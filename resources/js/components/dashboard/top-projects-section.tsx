import { usePage } from '@inertiajs/react';
import { Clock } from 'lucide-react';
import ProjectDonut from '@/components/dashboard/project-donut';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import type { DashboardTopProjects } from '@/types/dashboard';

type PageProps = {
    topProjects: DashboardTopProjects;
};

type Props = {
    readonly centerLabel?: string;
};

export default function TopProjectsSection({ centerLabel }: Props) {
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
            centerLabel={centerLabel}
        />
    );
}
