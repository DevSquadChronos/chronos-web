import { usePage } from '@inertiajs/react';
import { ChartColumn, Table2 } from 'lucide-react';
import { useState } from 'react';
import ProjectDonut from '@/components/dashboard/project-donut';
import SectionCard, {
    ChartSkeleton,
    SectionLink,
    TableSkeleton,
} from '@/components/dashboard/section-card';
import { NothingToShowYet } from '@/components/dashboard/section-empty-state';
import { formatDashboardDuration } from '@/lib/dashboard';
import { colorForProjectRank } from '@/lib/project-colors';
import { cn } from '@/lib/utils';
import type { DashboardTopProjects } from '@/types/dashboard';

type PageProps = {
    topProjects: DashboardTopProjects;
};

type View = 'chart' | 'table';

type Props = {
    readonly centerLabel?: string;
    readonly meta: string;
    readonly reportHref?: string;
    readonly quietBody?: string;
};

function ProjectsTable({
    topProjects,
}: {
    readonly topProjects: Readonly<DashboardTopProjects>;
}) {
    return (
        <div className="overflow-hidden rounded-lg border border-divider">
            <table className="w-full text-[13px]/[18px] font-medium text-body">
                <caption className="sr-only">Time by project</caption>
                <thead className="[--band-end:var(--color-oxford)] [background:radial-gradient(60%_260%_at_0_0,rgb(122_52_173/0.55),transparent_60%),linear-gradient(180deg,#140b2e,var(--band-end))] dark:[--band-end:#0b1122]">
                    <tr className="h-11 text-xs font-bold tracking-[0.08em] text-white uppercase">
                        <th scope="col" className="px-4 text-left">
                            Project
                        </th>
                        <th scope="col" className="px-4 text-right">
                            Time
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {topProjects.slices.map((slice, rank) => (
                        <tr
                            key={slice.key}
                            className="h-11 border-t border-divider"
                        >
                            <td className="max-w-0 px-4">
                                <span className="flex items-center gap-2">
                                    <span
                                        aria-hidden="true"
                                        className={cn(
                                            'size-2.5 shrink-0 rounded-[2px]',
                                            colorForProjectRank(
                                                slice.key,
                                                rank,
                                            ),
                                        )}
                                    />
                                    <span className="truncate">
                                        {slice.label}
                                    </span>
                                </span>
                            </td>
                            <td className="px-4 text-right font-semibold whitespace-nowrap text-foreground tabular-nums">
                                {formatDashboardDuration(slice.seconds)}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

function TopProjectsContent({
    view,
    centerLabel,
    quietBody,
}: {
    readonly view: View;
    readonly centerLabel?: string;
    readonly quietBody?: string;
}) {
    const { topProjects } = usePage<PageProps>().props;

    if (topProjects.slices.length === 0) {
        return <NothingToShowYet body={quietBody} />;
    }

    return view === 'table' ? (
        <ProjectsTable topProjects={topProjects} />
    ) : (
        <ProjectDonut
            slices={topProjects.slices}
            totalSeconds={topProjects.totalSeconds}
            centerLabel={centerLabel}
        />
    );
}

export default function TopProjectsSection({
    centerLabel,
    meta,
    reportHref,
    quietBody,
}: Props) {
    const [view, setView] = useState<View>('chart');
    const isTable = view === 'table';
    const ToggleIcon = isTable ? ChartColumn : Table2;

    return (
        <SectionCard
            title="Top projects"
            meta={meta}
            slot="topProjects"
            fallback={isTable ? <TableSkeleton /> : <ChartSkeleton />}
            action={
                <>
                    {reportHref === undefined ? null : (
                        <SectionLink href={reportHref}>
                            Projects report
                        </SectionLink>
                    )}
                    <button
                        type="button"
                        aria-pressed={isTable}
                        aria-label={isTable ? 'Show as chart' : 'Show as table'}
                        onClick={() => setView(isTable ? 'chart' : 'table')}
                        className="flex size-[30px] items-center justify-center rounded-full text-body transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <ToggleIcon className="size-4" aria-hidden="true" />
                    </button>
                </>
            }
        >
            <TopProjectsContent
                view={view}
                centerLabel={centerLabel}
                quietBody={quietBody}
            />
        </SectionCard>
    );
}
