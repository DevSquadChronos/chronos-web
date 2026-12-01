import { usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { Activity, Clock, Coffee, User } from 'lucide-react';
import type { ReactNode } from 'react';
import { SkeletonBlock } from '@/components/dashboard/section-card';
import DashboardWidget from '@/components/dashboard-widget';
import { Card } from '@/components/ui/card';
import { formatDashboardDuration, SECTION_CARD_CLASSES } from '@/lib/dashboard';
import type {
    CompanyDashboardPageProps,
    CompanyKpis,
} from '@/types/company-dashboard';
import ChangeBadge from './change-badge';
import { formatHours, formatPercentValue } from './format';

type KpiCardProps = {
    readonly label: string;
    readonly icon: LucideIcon;
    readonly render: (kpis: CompanyKpis) => ReactNode;
};

function KpiCard({ label, icon: Icon, render }: KpiCardProps) {
    const { kpis } = usePage<CompanyDashboardPageProps>().props;

    return (
        <Card className={`${SECTION_CARD_CLASSES} gap-3 p-5`}>
            <div className="flex items-center justify-between gap-2">
                <p className="text-xs font-semibold tracking-[0.08em] text-muted-foreground uppercase">
                    {label}
                </p>
                <Icon className="size-4 text-brand" aria-hidden="true" />
            </div>
            <DashboardWidget
                slot="kpis"
                fallback={
                    <div
                        className="flex flex-col gap-2"
                        role="status"
                        aria-label="Loading"
                    >
                        <SkeletonBlock className="h-8 w-24" />
                        <SkeletonBlock className="h-3 w-32" />
                    </div>
                }
            >
                {kpis === undefined ? null : render(kpis)}
            </DashboardWidget>
        </Card>
    );
}

function KpiValue({
    value,
    children,
}: Readonly<{ value: string; children?: ReactNode }>) {
    return (
        <div className="flex flex-col gap-1.5">
            <p className="text-3xl/9 font-extrabold tracking-[-0.02em] text-foreground tabular-nums">
                {value}
            </p>
            <div className="flex flex-wrap items-center gap-1.5 text-[13px]/[18px] font-medium text-muted-foreground">
                {children}
            </div>
        </div>
    );
}

export default function KpiCards() {
    return (
        <div className="grid grid-cols-1 gap-4 @min-[640px]:grid-cols-2 @min-[1100px]:grid-cols-4">
            <KpiCard
                label="Tracked hours"
                icon={Clock}
                render={(kpis) => (
                    <KpiValue value={formatHours(kpis.trackedSeconds)}>
                        <ChangeBadge change={kpis.trackedChange} unit="%" />
                        vs previous period
                    </KpiValue>
                )}
            />
            <KpiCard
                label="Avg tracked per person"
                icon={User}
                render={(kpis) => (
                    <div className="flex flex-col gap-1.5">
                        <KpiValue
                            value={formatDashboardDuration(
                                kpis.avgPerPersonDaySeconds,
                            )}
                        >
                            <ChangeBadge
                                change={kpis.avgPerPersonChange}
                                unit="m"
                            />
                            per working day
                        </KpiValue>
                        <p className="flex flex-wrap items-center gap-1.5 text-[13px]/[18px] font-medium text-muted-foreground">
                            <span className="inline-flex items-center rounded-full bg-muted px-1.5 py-0.5 text-[11px]/4 font-semibold text-muted-foreground tabular-nums">
                                {Math.round(
                                    kpis.avgPerPersonMonthSeconds / 3600,
                                ).toLocaleString('en-US')}
                                h
                            </span>
                            <span>average per month</span>
                        </p>
                    </div>
                )}
            />
            <KpiCard
                label="Idle time"
                icon={Coffee}
                render={(kpis) => (
                    <KpiValue value={formatPercentValue(kpis.idlePercent)}>
                        <ChangeBadge change={kpis.idleChange} unit="pt" />
                        of tracked time
                    </KpiValue>
                )}
            />
            <KpiCard
                label="Tracking today"
                icon={Activity}
                render={(kpis) => (
                    <KpiValue
                        value={`${kpis.trackingNow} of ${kpis.activeMembers}`}
                    >
                        People with the agent active
                    </KpiValue>
                )}
            />
        </div>
    );
}
