import { usePage } from '@inertiajs/react';
import {
    SectionCardHeader,
    SectionLink,
    TableSkeleton,
} from '@/components/dashboard/section-card';
import DashboardWidget from '@/components/dashboard-widget';
import { index as projectsIndex } from '@/routes/projects';
import type { CompanyDashboardPageProps } from '@/types/company-dashboard';
import ChangeBadge from './change-badge';
import { formatHours, formatPercentValue } from './format';

type Props = {
    readonly organization: string;
};

const TOP = 6;

const HEAD_CLASSES =
    'px-3 text-left text-xs font-bold tracking-[0.08em] whitespace-nowrap text-white uppercase first:pl-6 last:pr-6';

const CELL_CLASSES = 'px-3 py-3.5 first:pl-6 last:pr-6';

function ProjectRows() {
    const { timeByProject } = usePage<CompanyDashboardPageProps>().props;

    if (timeByProject === undefined) {
        return null;
    }

    if (timeByProject.rows.length === 0) {
        return (
            <p className="rounded-2xl border border-border bg-card py-8 text-center text-sm font-medium text-muted-foreground">
                No time tracked in this period.
            </p>
        );
    }

    return (
        <div className="overflow-hidden rounded-2xl border border-border bg-card">
            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <caption className="sr-only">Time by project</caption>
                    <thead className="[--band-end:var(--color-oxford)] [background:radial-gradient(60%_260%_at_0_0,rgb(122_52_173/0.55),transparent_60%),linear-gradient(180deg,#140b2e,var(--band-end))] dark:[--band-end:#0b1122]">
                        <tr className="h-11">
                            <th scope="col" className={HEAD_CLASSES}>
                                Project
                            </th>
                            <th
                                scope="col"
                                className={`${HEAD_CLASSES} text-right`}
                            >
                                Hours
                            </th>
                            <th scope="col" className={HEAD_CLASSES}>
                                Share
                            </th>
                            <th scope="col" className={HEAD_CLASSES}>
                                Change
                            </th>
                            <th
                                scope="col"
                                className={`${HEAD_CLASSES} text-right`}
                            >
                                People
                            </th>
                        </tr>
                    </thead>
                    <tbody className="[&>tr:nth-child(even)]:bg-muted/45 dark:[&>tr:nth-child(even)]:bg-white/[0.025]">
                        {timeByProject.rows.map((row) => (
                            <tr
                                key={row.projectId}
                                className="border-b border-divider last:border-0"
                            >
                                <td className={CELL_CLASSES}>
                                    <p className="font-semibold text-foreground">
                                        {row.name}
                                    </p>
                                    {row.team === null ? null : (
                                        <p className="text-[13px]/[18px] font-medium text-muted-foreground">
                                            {row.team}
                                        </p>
                                    )}
                                </td>
                                <td
                                    className={`${CELL_CLASSES} text-right font-semibold whitespace-nowrap tabular-nums`}
                                >
                                    {formatHours(row.trackedSeconds)}
                                </td>
                                <td className={CELL_CLASSES}>
                                    <div className="flex items-center gap-3">
                                        <div
                                            className="h-1.5 w-12 shrink-0 overflow-hidden rounded-full bg-muted"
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
                                            {formatPercentValue(
                                                row.sharePercent,
                                            )}
                                        </span>
                                    </div>
                                </td>
                                <td className={CELL_CLASSES}>
                                    <ChangeBadge change={row.change} unit="%" />
                                </td>
                                <td
                                    className={`${CELL_CLASSES} text-right tabular-nums`}
                                >
                                    {row.people}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

function ViewAllLink({ organization }: Props) {
    const { timeByProject } = usePage<CompanyDashboardPageProps>().props;

    if (timeByProject === undefined || timeByProject.totalProjects <= TOP) {
        return undefined;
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
        <div className="flex min-w-0 flex-col">
            <SectionCardHeader
                title="Time by project"
                subtitle={subtitle}
                action={<ViewAllLink organization={organization} />}
            />
            <DashboardWidget slot="timeByProject" fallback={<TableSkeleton />}>
                <ProjectRows />
            </DashboardWidget>
        </div>
    );
}
