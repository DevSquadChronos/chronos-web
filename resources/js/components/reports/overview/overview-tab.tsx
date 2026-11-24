import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import HoursByProjectSection from '@/components/reports/hours-by-project/hours-by-project-section';
import ActivitySummaryTable from '@/components/reports/overview/activity-summary-table';
import HoursHeatmap from '@/components/reports/overview/hours-heatmap';
import OverviewSummaryCards from '@/components/reports/overview/overview-summary-cards';
import { formatDateRange } from '@/lib/calendar';
import { useFormat } from '@/lib/format';
import { exportMethod as hoursByProjectExport } from '@/routes/reports/hours-by-project';
import type { DashboardWindow } from '@/types/dashboard';
import type { ProjectOption } from '@/types/projects';
import type {
    ReportFilters,
    ReportsPageProps,
    TeamOption,
} from '@/types/reports';

type Props = {
    readonly organization: string;
    readonly query: Readonly<Record<string, string | string[]>>;
    readonly window: Readonly<DashboardWindow>;
    readonly filters: Readonly<ReportFilters>;
    readonly teamOptions: readonly TeamOption[];
    readonly projectOptions: readonly ProjectOption[];
};

function labelsOf(
    selected: readonly string[],
    options: readonly { value: string; label: string }[],
): string[] {
    return options
        .filter((option) => selected.includes(option.value))
        .map((option) => option.label);
}

export default function OverviewTab({
    organization,
    query,
    window,
    filters,
    teamOptions,
    projectOptions,
}: Props) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const { overview } = usePage<Pick<ReportsPageProps, 'overview'>>().props;
    const range = formatDateRange(
        window.startDate,
        window.endDate,
        true,
        locale,
    );
    const filterContext = [
        ...labelsOf(filters.projects, projectOptions),
        ...labelsOf(filters.teams, teamOptions),
    ]
        .map((label) => ` · ${label}`)
        .join('');
    const people =
        overview === undefined
            ? ''
            : `${t('reports.people.count', { count: overview.people.length })} · `;
    const caption = `${people}${range}${filterContext}`;

    return (
        <div className="flex flex-col gap-8">
            <OverviewSummaryCards overview={overview} caption={caption} />
            <ActivitySummaryTable
                organization={organization}
                query={query}
                overview={overview}
                caption={caption}
            />
            <HoursHeatmap
                organization={organization}
                query={query}
                overview={overview}
                range={range}
            />
            <HoursByProjectSection
                range={range}
                exportHref={(group) =>
                    hoursByProjectExport.url(
                        { organization },
                        { query: { ...query, group } },
                    )
                }
            />
        </div>
    );
}
