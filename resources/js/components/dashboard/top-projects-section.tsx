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
import {
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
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
                <TableHeader>
                    <TableRow>
                        <TableHead>Project</TableHead>
                        <TableHead className="text-right">Time</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {topProjects.slices.map((slice, rank) => (
                        <TableRow key={slice.key}>
                            <TableCell className="max-w-0">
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
                            </TableCell>
                            <TableCell className="text-right font-semibold text-foreground tabular-nums">
                                {formatDashboardDuration(slice.seconds)}
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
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
