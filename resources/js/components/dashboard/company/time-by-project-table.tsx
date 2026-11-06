import { usePage } from '@inertiajs/react';
import SectionCard, {
    SectionLink,
    TableSkeleton,
} from '@/components/dashboard/section-card';
import { index as projectsIndex } from '@/routes/projects';
import type { CompanyDashboardPageProps } from '@/types/company-dashboard';
import ChangeBadge from './change-badge';
import { formatHours, formatPercentValue } from './format';

type Props = {
    readonly organization: string;
};

const TOP = 6;

function ProjectRows() {
    const { timeByProject } = usePage<CompanyDashboardPageProps>().props;

    if (timeByProject === undefined) {
        return null;
    }

    if (timeByProject.rows.length === 0) {
        return (
            <p className="py-8 text-center text-sm font-medium text-muted-foreground">
                No time tracked in this period.
            </p>
        );
    }

    return (
        <div>
            <table className="w-full text-sm">
                <thead>
                    <tr className="border-b border-border text-left text-[11px]/4 font-semibold tracking-[0.08em] text-muted-foreground uppercase">
                        <th scope="col" className="py-2 pr-2 font-semibold">
                            Project
                        </th>
                        <th
                            scope="col"
                            className="py-2 pr-2 text-right font-semibold"
                        >
                            Hours
                        </th>
                        <th scope="col" className="py-2 pr-2 font-semibold">
                            Share
                        </th>
                        <th scope="col" className="py-2 pr-2 font-semibold">
                            Change
                        </th>
                        <th
                            scope="col"
                            className="py-2 text-right font-semibold"
                        >
                            People
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {timeByProject.rows.map((row) => (
                        <tr
                            key={row.projectId}
                            className="border-b border-divider last:border-0"
                        >
                            <td className="py-3 pr-2">
                                <p className="font-semibold text-foreground">
                                    {row.name}
                                </p>
                                {row.team === null ? null : (
                                    <p className="text-[13px]/[18px] font-medium text-muted-foreground">
                                        {row.team}
                                    </p>
                                )}
                            </td>
                            <td className="py-3 pr-2 text-right font-semibold tabular-nums">
                                {formatHours(row.trackedSeconds)}
                            </td>
                            <td className="py-3 pr-2">
                                <div className="flex items-center gap-2">
                                    <div
                                        className="hidden h-1.5 w-12 overflow-hidden rounded-full bg-muted @min-[1280px]:block"
                                        aria-hidden="true"
                                    >
                                        <div
                                            className="h-full rounded-full bg-series-1"
                                            style={{
                                                width: `${Math.min(100, row.sharePercent)}%`,
                                            }}
                                        />
                                    </div>
                                    <span className="text-muted-foreground tabular-nums">
                                        {formatPercentValue(row.sharePercent)}
                                    </span>
                                </div>
                            </td>
                            <td className="py-3 pr-2">
                                <ChangeBadge change={row.change} unit="%" />
                            </td>
                            <td className="py-3 text-right tabular-nums">
                                {row.people}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

function ViewAllLink({ organization }: Props) {
    const { timeByProject } = usePage<CompanyDashboardPageProps>().props;

    if (timeByProject === undefined || timeByProject.totalProjects <= TOP) {
        return null;
    }

    return (
        <SectionLink href={projectsIndex.url({ organization })}>
            View all {timeByProject.totalProjects} projects
        </SectionLink>
    );
}

export default function TimeByProjectTable({ organization }: Props) {
    const { timeByProject } = usePage<CompanyDashboardPageProps>().props;
    const subtitle =
        timeByProject === undefined
            ? 'Top projects, sorted by hours'
            : `Top ${Math.min(TOP, timeByProject.totalProjects)} of ${timeByProject.totalProjects} projects, sorted by hours`;

    return (
        <SectionCard
            title="Time by project"
            subtitle={subtitle}
            action={<ViewAllLink organization={organization} />}
            slot="timeByProject"
            fallback={<TableSkeleton />}
        >
            <ProjectRows />
        </SectionCard>
    );
}
