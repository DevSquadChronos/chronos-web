import {
    ChartColumn,
    ChevronsUpDown,
    Clock,
    CloudDownload,
    Folder,
    LayoutGrid,
    MonitorCheck,
    MonitorPlay,
    Plane,
    Settings,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import MetricBar from '@/components/dashboard/metric-bar';
import ProjectDonut from '@/components/dashboard/project-donut';
import { MetricCard } from '@/components/dashboard/summary-metrics';
import {
    TIMELINE_SEGMENTS,
    TIMELINE_TICKS,
    timelinePercent,
} from '@/components/landing/hero/timeline-scale';
import {
    ME,
    PROJECTS,
    TASKS,
    projectOf,
} from '@/components/landing/mocks/data';
import {
    CLOCK_FORMAT,
    trackedMinutesAt,
    workdayDate,
} from '@/components/landing/workday/time';
import { DAY_END_MINUTE } from '@/components/landing/workday/workday-context';
import chronosMark from '@/images/chronos-mark.png';
import { formatPercent } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { colorForProjectRank } from '@/lib/project-colors';
import { cn } from '@/lib/utils';
import type { DashboardProjectSlice } from '@/types/dashboard';

const ORGANIZATION = 'Acme Studio';
const ROLE = 'Developer';
const WEEK_SECONDS = 109_800;
const PRODUCTIVE_SECONDS = 26_100;

/** Time tracked today, matching the timeline bar. */
const DAY_TRACKED_SECONDS = trackedMinutesAt(DAY_END_MINUTE) * 60;
const MEETING_SECONDS = 4500;
const IDLE_SECONDS = 840;
const MANUAL_SECONDS = 1500;
const UNPRODUCTIVE_SECONDS = 600;

const MARK_MASK = `url(${chronosMark}) center / contain no-repeat`;

type MockNavItem = {
    readonly titleKey: string;
    readonly icon: LucideIcon;
    readonly isActive?: boolean;
};

const NAV_ITEMS: readonly MockNavItem[] = [
    { titleKey: 'Dashboard', icon: LayoutGrid, isActive: true },
    { titleKey: 'Screencasts', icon: MonitorPlay },
    { titleKey: 'Edit time', icon: Clock },
    { titleKey: 'Time off', icon: Plane },
    { titleKey: 'Reports', icon: ChartColumn },
    { titleKey: 'Members', icon: Users },
    { titleKey: 'Projects', icon: Folder },
    { titleKey: 'Settings', icon: Settings },
];

const PERIOD_KEYS: readonly string[] = ['Today', 'Yesterday', 'This week'];

const TRACKED_TASKS = [...TASKS.filter((task) => task.trackedToday > 0)].sort(
    (a, b) => b.trackedToday - a.trackedToday,
);

const TASK_SECONDS = TRACKED_TASKS.reduce(
    (sum, task) => sum + task.trackedToday,
    0,
);

const PROJECT_SLICES: readonly DashboardProjectSlice[] = PROJECTS.map(
    (project) => {
        const seconds = TASKS.filter(
            (task) => task.projectId === project.id,
        ).reduce((sum, task) => sum + task.trackedToday, 0);

        return {
            key: project.id,
            label: project.name,
            seconds,
            percentage: Math.round((seconds / TASK_SECONDS) * 100),
        };
    },
)
    .filter((slice) => slice.seconds > 0)
    .sort((a, b) => b.seconds - a.seconds);

const PROJECT_RANK = new Map(
    PROJECT_SLICES.map((slice, rank) => [slice.key, rank]),
);

function MockSidebar() {
    const { t } = useTranslation();

    return (
        <div className="relative m-2 flex w-[256px] shrink-0 flex-col overflow-hidden rounded-[20px] border border-sidebar-border bg-sidebar bg-(image:--sidebar-material) text-sidebar-foreground">
            <span className="pointer-events-none absolute top-[38%] -right-[40%] -left-[40%] h-[260px] -rotate-12 rounded-[50%] border-t border-[rgb(212_196_234/0.06)] bg-[linear-gradient(180deg,rgb(95_32_135/0.11),transparent_60%)]" />
            <div className="relative flex flex-col gap-6 px-3 pt-5">
                <div className="flex h-10 items-center gap-2 px-1.5">
                    <span
                        className="block aspect-[1024/982] w-9 flex-none bg-[linear-gradient(110deg,#C9C9D0_0%,#F7F7F9_20%,#9D9DA7_38%,#E9E9ED_46%,#FFFFFF_50%,#B3B3BC_58%,#EDEDF0_80%,#BDBDC5_100%)]"
                        style={{ mask: MARK_MASK, WebkitMask: MARK_MASK }}
                    />
                    <span className="bg-[linear-gradient(160deg,#FFFFFF_0%,#E4E4E9_18%,#9D9DA7_42%,#F6F6F8_56%,#B3B3BC_74%,#EDEDF0_100%)] bg-clip-text text-lg/5 font-extrabold tracking-[-0.035em] text-transparent">
                        Chronos
                    </span>
                </div>
                <div className="flex h-11 items-center gap-2.5 rounded-2xl bg-sidebar-selected pr-2.5 pl-[5px] text-sidebar-accent-foreground">
                    <span className="flex size-7.5 shrink-0 items-center justify-center rounded-[10px] bg-sidebar-primary text-xs font-bold text-sidebar-primary-foreground">
                        {ORGANIZATION.charAt(0)}
                    </span>
                    <span className="flex-1 truncate text-sm font-semibold">
                        {ORGANIZATION}
                    </span>
                    <ChevronsUpDown className="size-4 text-sidebar-faint" />
                </div>
            </div>
            <ul className="relative mt-6 flex flex-col gap-1.5 px-3">
                {NAV_ITEMS.map((item) => (
                    <li key={item.titleKey} className="relative">
                        {item.isActive && (
                            <span className="absolute inset-y-2 -left-3 w-[3px] rounded-r-[3px] bg-electric shadow-[0_0_12px_1px_rgb(83_244_255/0.65)]" />
                        )}
                        <span
                            className={cn(
                                'flex h-10 items-center gap-3 rounded-2xl px-2.5 text-sm font-medium text-sidebar-item [&>svg]:size-[18px] [&>svg]:text-sidebar-icon',
                                item.isActive &&
                                    'bg-sidebar-selected font-semibold text-sidebar-accent-foreground [&>svg]:text-sidebar-accent-foreground',
                            )}
                        >
                            <item.icon />
                            {t(item.titleKey)}
                        </span>
                    </li>
                ))}
            </ul>
            <div className="relative mx-3 mt-auto mb-3 flex items-center gap-2.5 border-t border-sidebar-rule p-1 pt-4">
                <span className="flex size-8 shrink-0 items-center justify-center rounded-full bg-[#7a34ad] text-xs font-bold text-white">
                    {ME.initials}
                </span>
                <span className="flex min-w-0 flex-1 flex-col">
                    <span className="truncate text-[13px]/[18px] font-semibold text-sidebar-accent-foreground">
                        {ME.name}
                    </span>
                    <span className="truncate text-xs font-medium text-sidebar-faint">
                        {ROLE}
                    </span>
                </span>
                <ChevronsUpDown className="size-3.5 text-sidebar-faint" />
            </div>
        </div>
    );
}

function MockCard({
    title,
    meta,
    className,
    children,
}: {
    readonly title: string;
    readonly meta?: string;
    readonly className?: string;
    readonly children: ReactNode;
}) {
    return (
        <div
            className={cn(
                'flex flex-col rounded-2xl border border-border bg-card p-6',
                className,
            )}
        >
            <div className="flex flex-col gap-0.5 pb-4">
                <p className="text-base/6 font-bold text-foreground">{title}</p>
                {meta && (
                    <p className="text-[13px]/[18px] font-medium text-muted-foreground">
                        {meta}
                    </p>
                )}
            </div>
            {children}
        </div>
    );
}

/** The personal dashboard inside the app shell, with sample data, for the hero. */
export default function DashboardMock() {
    const { t } = useTranslation();
    const format = useFormat();

    return (
        <div className="flex size-full bg-background font-sans text-sm text-foreground tabular-nums">
            <MockSidebar />
            <div className="flex min-w-0 flex-1 flex-col gap-4 overflow-hidden p-4 pl-3">
                <div className="flex flex-col gap-5">
                    <div className="flex items-start justify-between gap-4">
                        <div className="flex flex-col gap-1">
                            <div className="flex items-center gap-2">
                                <p className="text-3xl/9 font-extrabold tracking-[-0.025em] text-foreground">
                                    {ME.name}
                                </p>
                                <span className="rounded-full border border-input px-2.5 py-0.5 text-xs font-semibold text-body">
                                    {t('Dashboard')}
                                </span>
                            </div>
                            <p className="text-sm/5 font-medium text-muted-foreground">
                                {[
                                    ROLE,
                                    PROJECTS.slice(0, 2)
                                        .map((project) => project.name)
                                        .join(', '),
                                    t('Today'),
                                ].join(' · ')}
                            </p>
                        </div>
                        <span className="inline-flex h-8 items-center gap-1.5 rounded-full border border-input px-3 text-[13px]/[18px] font-semibold text-foreground">
                            <CloudDownload className="size-4" />
                            {t('Export')}
                        </span>
                    </div>
                    <div className="flex justify-end">
                        <div className="flex h-[42px] gap-0.5 rounded-2xl border border-input bg-card p-1">
                            {PERIOD_KEYS.map((periodKey, position) => (
                                <span
                                    key={periodKey}
                                    className={cn(
                                        'flex h-8 items-center rounded-lg px-3.5 text-[13px]/[18px] font-medium text-muted-foreground',
                                        position === 0 &&
                                            'bg-segment font-semibold text-white',
                                    )}
                                >
                                    {t(periodKey)}
                                </span>
                            ))}
                        </div>
                    </div>
                </div>

                <div className="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] gap-4">
                    <div className="grid grid-cols-2 gap-4">
                        <MetricCard
                            isFeatured
                            label={t('Time tracked')}
                            icon={Clock}
                            value={format.duration(DAY_TRACKED_SECONDS)}
                            meta={t('{{duration}} this week', {
                                duration: format.duration(WEEK_SECONDS),
                            })}
                        />
                        <MetricCard
                            label={t('Productive usage')}
                            icon={MonitorCheck}
                            value={format.duration(PRODUCTIVE_SECONDS)}
                            meta={t('{{percent}} of tracked time', {
                                percent: formatPercent(
                                    PRODUCTIVE_SECONDS,
                                    DAY_TRACKED_SECONDS,
                                ),
                            })}
                        />
                    </div>
                    <div className="grid grid-cols-2 content-center gap-x-6 gap-y-5 rounded-2xl border border-border bg-card p-6">
                        <MetricBar
                            label={t('Meeting time')}
                            seconds={MEETING_SECONDS}
                            totalSeconds={DAY_TRACKED_SECONDS}
                        />
                        <MetricBar
                            label={t('Idle minutes')}
                            seconds={IDLE_SECONDS}
                            totalSeconds={DAY_TRACKED_SECONDS}
                        />
                        <MetricBar
                            label={t('Unproductive usage')}
                            seconds={UNPRODUCTIVE_SECONDS}
                            totalSeconds={DAY_TRACKED_SECONDS}
                            tone="danger"
                        />
                        <MetricBar
                            label={t('Manual time')}
                            seconds={MANUAL_SECONDS}
                            totalSeconds={DAY_TRACKED_SECONDS}
                            tone="adjusted"
                        />
                    </div>
                </div>

                <MockCard title={t('Timeline')}>
                    <div className="relative h-6 overflow-hidden rounded-lg bg-muted">
                        {TIMELINE_SEGMENTS.map((segment) => (
                            <span
                                key={segment.key}
                                className="absolute inset-y-0 bg-timeline-worked"
                                style={{
                                    left: `${segment.left}%`,
                                    width: `${segment.width}%`,
                                }}
                            />
                        ))}
                    </div>
                    <div className="relative mt-2 h-4 text-xs font-medium text-muted-foreground">
                        {TIMELINE_TICKS.map((minute) => (
                            <span
                                key={minute}
                                className="absolute -translate-x-1/2 first:translate-x-0 last:-translate-x-full"
                                style={{ left: `${timelinePercent(minute)}%` }}
                            >
                                {format.date(workdayDate(minute), CLOCK_FORMAT)}
                            </span>
                        ))}
                    </div>
                </MockCard>

                <div className="grid grid-cols-2 gap-4">
                    <MockCard title={t('Top projects')} meta={t('Today')}>
                        <ProjectDonut
                            slices={PROJECT_SLICES}
                            totalSeconds={TASK_SECONDS}
                        />
                    </MockCard>
                    <MockCard title={t('Top tasks')} meta={t('Today')}>
                        <ul className="flex flex-col divide-y divide-divider">
                            {TRACKED_TASKS.map((task) => (
                                <li
                                    key={task.id}
                                    className="grid grid-cols-[10px_minmax(0,1fr)_auto] items-center gap-3 py-2.5"
                                >
                                    <span
                                        className={cn(
                                            'size-2.5 rounded-[2px]',
                                            colorForProjectRank(
                                                task.projectId,
                                                PROJECT_RANK.get(
                                                    task.projectId,
                                                ) ?? -1,
                                            ),
                                        )}
                                    />
                                    <span className="flex min-w-0 flex-col">
                                        <span className="truncate font-semibold text-foreground">
                                            {task.title}
                                        </span>
                                        <span className="truncate text-[13px]/[18px] font-medium text-muted-foreground">
                                            {[
                                                task.jiraKey,
                                                projectOf(task).name,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                    </span>
                                    <span className="font-semibold text-foreground">
                                        {format.duration(task.trackedToday)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </MockCard>
                </div>
            </div>
        </div>
    );
}
