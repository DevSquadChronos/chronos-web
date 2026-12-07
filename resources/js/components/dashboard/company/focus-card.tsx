import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import SectionCard, { TextSkeleton } from '@/components/dashboard/section-card';
import { useFormat } from '@/lib/format';
import type { CompanyDashboardPageProps } from '@/types/company-dashboard';
import ChangeBadge from './change-badge';

function Focus() {
    const { t } = useTranslation();
    const { duration } = useFormat();
    const { focus } = usePage<CompanyDashboardPageProps>().props;

    if (focus === undefined) {
        return null;
    }

    if (focus.companyAverageSeconds === null) {
        return (
            <p className="py-8 text-center text-sm font-medium text-muted-foreground">
                {t('No activity recorded in this period.')}
            </p>
        );
    }

    const max =
        Math.max(
            focus.companyAverageSeconds,
            ...focus.byTeam.map((team) => team.averageSeconds),
        ) * 1.15;
    const averageLeft = `${(focus.companyAverageSeconds / max) * 100}%`;

    return (
        <div className="flex flex-col gap-5">
            <div className="flex flex-wrap items-center gap-2">
                <p className="text-3xl/9 font-extrabold text-foreground tabular-nums">
                    {duration(focus.companyAverageSeconds)}
                </p>
                <span className="text-[13px]/[18px] font-medium text-muted-foreground">
                    {t('company average')}
                </span>
                <ChangeBadge change={focus.change} unit="m" />
            </div>

            <div className="flex flex-col gap-3">
                {focus.byTeam.map((team) => (
                    <div
                        key={team.slug}
                        className="flex items-center gap-3 text-sm"
                    >
                        <span className="w-36 shrink-0 truncate font-medium text-foreground">
                            {team.name}
                        </span>
                        <div
                            className="relative h-2 flex-1 rounded-full bg-muted"
                            aria-hidden="true"
                        >
                            <div
                                className="h-full rounded-full bg-series-1"
                                style={{
                                    width: `${(team.averageSeconds / max) * 100}%`,
                                }}
                            />
                            <div
                                className="absolute -top-1 -bottom-1 w-px border-l border-dashed border-foreground/60"
                                style={{ left: averageLeft }}
                            />
                        </div>
                        <span className="w-16 text-right font-mono text-xs font-semibold tabular-nums">
                            {duration(team.averageSeconds)}
                        </span>
                    </div>
                ))}
            </div>

            <p className="flex items-center gap-2 text-[13px]/[18px] font-medium text-muted-foreground">
                <span
                    className="w-4 border-t border-dashed border-foreground/60"
                    aria-hidden="true"
                />
                {t('Company average {{duration}}', {
                    duration: duration(focus.companyAverageSeconds),
                })}
            </p>
        </div>
    );
}

export default function FocusCard() {
    const { t } = useTranslation();

    return (
        <SectionCard
            title={t('Focus time')}
            subtitle={t('Average longest uninterrupted work block per day')}
            slot="focus"
            fallback={<TextSkeleton />}
        >
            <Focus />
        </SectionCard>
    );
}
