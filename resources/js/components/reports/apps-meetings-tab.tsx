import { Deferred, usePage } from '@inertiajs/react';
import {
    ChartSkeleton,
    DataTableSkeleton,
} from '@/components/dashboard/section-card';
import MeetingTimeTable from '@/components/reports/meeting-time-table';
import UnproductiveUsageChart from '@/components/reports/unproductive-usage-chart';
import { formatDateRange } from '@/lib/calendar';
import { useFormat } from '@/lib/format';
import { exportMethod as exportMeetings } from '@/routes/reports/apps-meetings';
import type { DashboardWindow } from '@/types/dashboard';
import type { AppsMeetingsProps } from '@/types/reports';

type Props = {
    readonly organization: string;
    readonly window: Readonly<DashboardWindow>;
    readonly query: Readonly<Record<string, string | string[]>>;
};

const LAYOUT_CLASSES =
    'grid grid-cols-1 items-start gap-6 @min-[1024px]:grid-cols-[minmax(280px,1fr)_minmax(0,2fr)]';

function AppsMeetingsSkeleton() {
    return (
        <div className={LAYOUT_CLASSES}>
            <div className="rounded-2xl border border-border bg-card p-6">
                <ChartSkeleton />
            </div>
            <div className="overflow-hidden rounded-2xl border border-border bg-card">
                <DataTableSkeleton />
            </div>
        </div>
    );
}

function AppsMeetingsContent({ organization, window, query }: Props) {
    const { appsMeetings } = usePage<AppsMeetingsProps>().props;
    const { locale } = useFormat();

    if (appsMeetings === undefined) {
        return null;
    }

    const rangeLabel = formatDateRange(
        window.startDate,
        window.endDate,
        true,
        locale,
    );
    const exportHref = exportMeetings.url(
        { organization },
        {
            query: Object.fromEntries(
                Object.entries(query).filter(
                    ([key, value]) => key !== 'tab' && value.length > 0,
                ),
            ),
        },
    );

    return (
        <div className={LAYOUT_CLASSES}>
            <UnproductiveUsageChart
                usage={appsMeetings.usage}
                peopleCount={appsMeetings.peopleCount}
                rangeLabel={rangeLabel}
            />
            <MeetingTimeTable
                meetings={appsMeetings.meetings}
                rangeLabel={rangeLabel}
                exportHref={exportHref}
            />
        </div>
    );
}

export default function AppsMeetingsTab(props: Props) {
    return (
        <Deferred data="appsMeetings" fallback={<AppsMeetingsSkeleton />}>
            <AppsMeetingsContent {...props} />
        </Deferred>
    );
}
