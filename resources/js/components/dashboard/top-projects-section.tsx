import { usePage } from '@inertiajs/react';
import { ChartColumn, Table2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import ProjectDonut from '@/components/dashboard/project-donut';
import SectionCard, {
    ChartSkeleton,
    SectionLink,
    TableSkeleton,
} from '@/components/dashboard/section-card';
import { NothingToShowYet } from '@/components/dashboard/section-empty-state';
import TruncatedText from '@/components/truncated-text';
import {
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useFormat } from '@/lib/format';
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
    const { t } = useTranslation();
    const { duration } = useFormat();

    return (
        <div className="overflow-hidden rounded-lg border border-divider">
            <table className="w-full text-[13px]/[18px] font-medium text-body">
                <caption className="sr-only">
                    {t('dashboard.timeByProject.title')}
                </caption>
                <TableHeader>
                    <TableRow>
                        <TableHead>{t('dashboard.table.project')}</TableHead>
                        <TableHead className="text-right">
                            {t('dashboard.table.time')}
                        </TableHead>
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
                                    <TruncatedText text={slice.label} />
                                </span>
                            </TableCell>
                            <TableCell className="text-right font-semibold text-foreground tabular-nums">
                                {duration(slice.seconds)}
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
    const { t } = useTranslation();
    const [view, setView] = useState<View>('chart');
    const isTable = view === 'table';
    const ToggleIcon = isTable ? ChartColumn : Table2;

    return (
        <SectionCard
            title={t('dashboard.topProjects.title')}
            meta={meta}
            slot="topProjects"
            fallback={isTable ? <TableSkeleton /> : <ChartSkeleton />}
            action={
                <>
                    {reportHref === undefined ? null : (
                        <SectionLink href={reportHref}>
                            {t('dashboard.topProjects.report')}
                        </SectionLink>
                    )}
                    <button
                        type="button"
                        aria-pressed={isTable}
                        aria-label={
                            isTable
                                ? t('dashboard.topProjects.showChart')
                                : t('dashboard.topProjects.showTable')
                        }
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
