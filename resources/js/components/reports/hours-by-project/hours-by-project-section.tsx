import { usePage } from '@inertiajs/react';
import { Download, FolderOpen } from 'lucide-react';
import { useState } from 'react';
import {
    PERIOD_LIST_CLASSES,
    PERIOD_TRIGGER_CLASSES,
} from '@/components/dashboard/period-tabs';
import {
    ChartSkeleton,
    DataTableSkeleton,
} from '@/components/dashboard/section-card';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import DashboardWidget from '@/components/dashboard-widget';
import HoursByProjectTable from '@/components/reports/hours-by-project/hours-by-project-table';
import type { HoursByProjectGrouping } from '@/components/reports/hours-by-project/hours-by-project-table';
import ProjectShareBars from '@/components/reports/hours-by-project/project-share-bars';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { formatRangeShort } from '@/lib/reports';
import type { DashboardWindow } from '@/types/dashboard';
import type { ReportsPageProps } from '@/types/reports';

type PageProps = Pick<ReportsPageProps, 'hoursByProject'>;

const FRAME_CLASSES =
    'overflow-hidden rounded-2xl border border-border bg-card';

const GROUPINGS: readonly { value: HoursByProjectGrouping; label: string }[] = [
    { value: 'project', label: 'Project' },
    { value: 'person', label: 'Person' },
];

function isGrouping(value: string): value is HoursByProjectGrouping {
    return GROUPINGS.some((grouping) => grouping.value === value);
}

function HoursByProjectSkeleton() {
    return (
        <div className="flex flex-col gap-3">
            <div className="rounded-2xl border border-border bg-card p-6">
                <ChartSkeleton />
            </div>
            <div className={FRAME_CLASSES}>
                <DataTableSkeleton />
            </div>
        </div>
    );
}

function HoursByProjectContent({
    window,
    groupBy,
}: {
    readonly window: Readonly<DashboardWindow>;
    readonly groupBy: HoursByProjectGrouping;
}) {
    const { hoursByProject } = usePage<PageProps>().props;

    if (hoursByProject === undefined || hoursByProject.projects.length === 0) {
        return (
            <SectionEmptyState
                icon={FolderOpen}
                tone="no-results"
                title="No time tracked"
                body="Nothing was tracked on any project in this period for the people shown."
            />
        );
    }

    return (
        <div className="flex flex-col gap-3">
            <ProjectShareBars
                slices={hoursByProject.slices}
                meta={formatRangeShort(window)}
            />
            <HoursByProjectTable
                key={groupBy}
                data={hoursByProject}
                groupBy={groupBy}
            />
        </div>
    );
}

type Props = {
    readonly window: Readonly<DashboardWindow>;
    readonly exportHref: (groupBy: HoursByProjectGrouping) => string;
};

export default function HoursByProjectSection({ window, exportHref }: Props) {
    const { hoursByProject } = usePage<PageProps>().props;
    const [groupBy, setGroupBy] = useState<HoursByProjectGrouping>('project');

    const count = hoursByProject?.projectCount;
    const range = formatRangeShort(window);
    const summary =
        count === undefined
            ? range
            : `${count} ${count === 1 ? 'project' : 'projects'} · ${range}`;

    return (
        <section
            aria-labelledby="hours-by-project-title"
            className="flex flex-col gap-3"
        >
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div className="flex min-w-0 flex-col gap-0.5">
                    <h2
                        id="hours-by-project-title"
                        className="text-xl/6 font-extrabold tracking-[-0.025em] text-foreground"
                    >
                        Hours by project
                    </h2>
                    <p className="text-sm/5 font-medium text-body">
                        {summary}. Open a row to see who worked on it. Sync
                        shows hours not yet in the OS hub.
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    <Tabs
                        value={groupBy}
                        onValueChange={(next) => {
                            if (isGrouping(next)) {
                                setGroupBy(next);
                            }
                        }}
                    >
                        <TabsList
                            aria-label="Group by"
                            className={PERIOD_LIST_CLASSES}
                        >
                            {GROUPINGS.map((grouping) => (
                                <TabsTrigger
                                    key={grouping.value}
                                    value={grouping.value}
                                    className={PERIOD_TRIGGER_CLASSES}
                                >
                                    {grouping.label}
                                </TabsTrigger>
                            ))}
                        </TabsList>
                    </Tabs>
                    <a
                        href={exportHref(groupBy)}
                        download
                        className="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-full border border-input px-3 text-[13px]/[18px] font-semibold text-foreground transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <Download className="size-4" aria-hidden="true" />
                        Export CSV
                    </a>
                </div>
            </div>

            <DashboardWidget
                slot="hoursByProject"
                fallback={<HoursByProjectSkeleton />}
            >
                <HoursByProjectContent window={window} groupBy={groupBy} />
            </DashboardWidget>
        </section>
    );
}
