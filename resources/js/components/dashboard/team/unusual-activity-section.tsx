import { usePage } from '@inertiajs/react';
import { CalendarX, Hourglass, Sparkles } from 'lucide-react';
import SectionEmptyState, {
    NothingToShowYet,
    TEAM_NOTHING_TO_SHOW_BODY,
} from '@/components/dashboard/section-empty-state';
import { formatDashboardDuration } from '@/lib/dashboard';
import { cn } from '@/lib/utils';
import type {
    DashboardPeriod,
    TeamDashboardAlert,
    TeamDashboardSummary,
    TeamDashboardUnusualActivity,
} from '@/types/dashboard';

type PageProps = {
    unusualActivity: TeamDashboardUnusualActivity;
    summary: TeamDashboardSummary;
};

type Props = {
    readonly period: DashboardPeriod;
};

function periodPhrase(period: DashboardPeriod): string {
    if (period === 'today' || period === 'yesterday') {
        return period;
    }

    return 'in this period';
}

function describe(alert: Readonly<TeamDashboardAlert>, when: string) {
    if (alert.type === 'idle') {
        return {
            key: `idle-${alert.userId}`,
            icon: Hourglass,
            chip: 'bg-muted text-muted-foreground',
            title: `${alert.name}: ${alert.idlePercent}% idle`,
            body: `${formatDashboardDuration(alert.idleSeconds)} with no keyboard or mouse activity, the highest of the people selected ${when}.`,
        };
    }

    return {
        key: 'absent',
        icon: CalendarX,
        chip: 'bg-danger-50 text-danger-700 dark:bg-danger-950 dark:text-danger-300',
        title: `${alert.days} ${alert.days === 1 ? 'day' : 'days'} absent`,
        body: `${alert.names.join(', ')} tracked no time on at least one workday ${when}.`,
    };
}

export default function UnusualActivitySection({ period }: Props) {
    const { unusualActivity, summary } = usePage<PageProps>().props;
    const when = periodPhrase(period);

    if (summary.trackedSeconds === 0) {
        return <NothingToShowYet body={TEAM_NOTHING_TO_SHOW_BODY} />;
    }

    if (unusualActivity.alerts.length === 0) {
        return (
            <SectionEmptyState
                icon={Sparkles}
                title="Nothing unusual"
                body={`No outliers among the people selected ${when}`}
            />
        );
    }

    return (
        <ul className="flex flex-col gap-4">
            {unusualActivity.alerts.map((alert) => {
                const {
                    key,
                    icon: Icon,
                    chip,
                    title,
                    body,
                } = describe(alert, when);

                return (
                    <li
                        key={key}
                        className="grid grid-cols-[auto_minmax(0,1fr)] items-start gap-3"
                    >
                        <span
                            aria-hidden="true"
                            className={cn(
                                'flex size-10 items-center justify-center rounded-full',
                                chip,
                            )}
                        >
                            <Icon className="size-5" />
                        </span>
                        <div className="flex min-w-0 flex-col gap-0.5">
                            <p className="text-sm/5 font-semibold text-foreground">
                                {title}
                            </p>
                            <p className="text-[13px]/[18px] font-medium text-pretty text-muted-foreground">
                                {body}
                            </p>
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}
