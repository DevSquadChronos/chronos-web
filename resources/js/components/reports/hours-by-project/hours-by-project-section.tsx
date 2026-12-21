import { usePage } from '@inertiajs/react';
import { FolderOpen } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    ChartSkeleton,
    DataTableSkeleton,
} from '@/components/dashboard/section-card';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import DashboardWidget from '@/components/dashboard-widget';
import ExportCsvButton from '@/components/export-csv-button';
import HoursByProjectTable from '@/components/reports/hours-by-project/hours-by-project-table';
import type { HoursByProjectGrouping } from '@/components/reports/hours-by-project/hours-by-project-table';
import ProjectShareBars from '@/components/reports/hours-by-project/project-share-bars';
import OverviewSection from '@/components/reports/overview/overview-section';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import {
    SEGMENTED_LIST_CLASSES,
    SEGMENTED_TRIGGER_CLASSES,
} from '@/lib/dashboard';
import type { ReportsPageProps } from '@/types/reports';

type PageProps = Pick<ReportsPageProps, 'hoursByProject'>;

const FRAME_CLASSES =
    'overflow-hidden rounded-2xl border border-border bg-card';

const GROUPINGS: readonly {
    value: HoursByProjectGrouping;
    labelKey: string;
}[] = [
    { value: 'project', labelKey: 'Project' },
    { value: 'person', labelKey: 'Person' },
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
    range,
    groupBy,
}: {
    readonly range: string;
    readonly groupBy: HoursByProjectGrouping;
}) {
    const { t } = useTranslation();
    const { hoursByProject } = usePage<PageProps>().props;

    if (hoursByProject === undefined || hoursByProject.projects.length === 0) {
        return (
            <SectionEmptyState
                icon={FolderOpen}
                tone="no-results"
                title={t('No time tracked')}
                body={t(
                    'Nothing was tracked on any project in this period for the people shown.',
                )}
            />
        );
    }

    return (
        <div className="flex flex-col gap-3">
            <ProjectShareBars slices={hoursByProject.slices} meta={range} />
            <HoursByProjectTable data={hoursByProject} groupBy={groupBy} />
        </div>
    );
}

type Props = {
    readonly range: string;
    readonly exportHref: (groupBy: HoursByProjectGrouping) => string;
};

export default function HoursByProjectSection({ range, exportHref }: Props) {
    const { t } = useTranslation();
    const { hoursByProject } = usePage<PageProps>().props;
    const [groupBy, setGroupBy] = useState<HoursByProjectGrouping>('project');

    const count = hoursByProject?.projectCount;
    const summary =
        count === undefined
            ? range
            : `${t('{{count}} projects', { count })} · ${range}`;

    return (
        <OverviewSection
            title={t('Hours by project')}
            subtitle={t('{{summary}}. Open a row to see who worked on it.', {
                summary,
            })}
            action={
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
                            aria-label={t('Group by')}
                            className={SEGMENTED_LIST_CLASSES}
                        >
                            {GROUPINGS.map((grouping) => (
                                <TabsTrigger
                                    key={grouping.value}
                                    value={grouping.value}
                                    className={SEGMENTED_TRIGGER_CLASSES}
                                >
                                    {t(grouping.labelKey)}
                                </TabsTrigger>
                            ))}
                        </TabsList>
                    </Tabs>
                    <ExportCsvButton
                        href={exportHref(groupBy)}
                        variant="button"
                    />
                </div>
            }
        >
            <DashboardWidget
                slot="hoursByProject"
                fallback={<HoursByProjectSkeleton />}
            >
                <HoursByProjectContent range={range} groupBy={groupBy} />
            </DashboardWidget>
        </OverviewSection>
    );
}
