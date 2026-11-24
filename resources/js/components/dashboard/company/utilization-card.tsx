import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import SectionCard, { TextSkeleton } from '@/components/dashboard/section-card';
import { Badge } from '@/components/ui/badge';
import { useFormat } from '@/lib/format';
import type { CompanyDashboardPageProps } from '@/types/company-dashboard';
import { formatHours, formatPercentValue } from './format';

const SCALE_MAX = 110;

function Teams() {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const { utilization } = usePage<CompanyDashboardPageProps>().props;

    if (utilization === undefined) {
        return null;
    }

    if (utilization.teams.length === 0) {
        return (
            <p className="py-8 text-center text-sm font-medium text-muted-foreground">
                {t('dashboard.utilization.noMembers')}
            </p>
        );
    }

    const targetLeft = `${(utilization.targetPercent / SCALE_MAX) * 100}%`;

    return (
        <div className="flex flex-col gap-4">
            {utilization.teams.map((team) => (
                <div key={team.slug} className="flex flex-col gap-1.5">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="text-sm font-semibold text-foreground">
                            {team.name}{' '}
                            <span className="font-mono text-xs font-medium text-muted-foreground">
                                {t('dashboard.utilization.trackedOf', {
                                    tracked: formatHours(
                                        team.trackedSeconds,
                                        locale,
                                    ),
                                    expected: formatHours(
                                        team.expectedSeconds,
                                        locale,
                                    ),
                                })}
                            </span>
                        </p>
                        {team.flag === null ? null : (
                            <Badge
                                variant="tint"
                                className={
                                    team.flag === 'over'
                                        ? 'bg-warning/10 text-warning dark:bg-warning/14 dark:text-warning'
                                        : undefined
                                }
                            >
                                <span
                                    aria-hidden="true"
                                    className="size-1.5 rounded-full bg-current"
                                />
                                {team.flag === 'over'
                                    ? t('dashboard.utilization.overCapacity')
                                    : t('dashboard.utilization.underCapacity')}
                            </Badge>
                        )}
                    </div>
                    <div className="flex items-center gap-3">
                        <div
                            className="relative h-2 flex-1 rounded-full bg-muted"
                            aria-hidden="true"
                        >
                            <div
                                className="h-full rounded-full bg-series-1"
                                style={{
                                    width: `${Math.min(100, ((team.percent ?? 0) / SCALE_MAX) * 100)}%`,
                                }}
                            />
                            <div
                                className="absolute -top-1 -bottom-1 w-px border-l border-dashed border-foreground/60"
                                style={{ left: targetLeft }}
                            />
                        </div>
                        <span className="w-12 text-right text-sm font-semibold tabular-nums">
                            {team.percent === null
                                ? '—'
                                : formatPercentValue(team.percent)}
                        </span>
                    </div>
                </div>
            ))}
            <p className="flex items-center gap-2 text-[13px]/[18px] font-medium text-muted-foreground">
                <span
                    className="w-4 border-t border-dashed border-foreground/60"
                    aria-hidden="true"
                />
                {t('dashboard.utilization.target', {
                    percent: utilization.targetPercent,
                })}
            </p>
        </div>
    );
}

export default function UtilizationCard() {
    const { t } = useTranslation();

    return (
        <SectionCard
            title={t('dashboard.utilization.title')}
            subtitle={t('dashboard.utilization.subtitle')}
            slot="utilization"
            fallback={<TextSkeleton />}
        >
            <Teams />
        </SectionCard>
    );
}
