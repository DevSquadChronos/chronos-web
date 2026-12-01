import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import SectionCard, { TextSkeleton } from '@/components/dashboard/section-card';
import { useFormat } from '@/lib/format';
import type { CompanyDashboardPageProps } from '@/types/company-dashboard';

function Signals() {
    const { t } = useTranslation();
    const { number } = useFormat();
    const { overwork } = usePage<CompanyDashboardPageProps>().props;

    if (overwork === undefined) {
        return null;
    }

    const tiles = [
        {
            key: 'over45h',
            value: overwork.over45h,
            label: t('people over 45h in a week', {
                count: overwork.over45h,
            }),
        },
        {
            key: 'weekends',
            value: overwork.weekends,
            label: t('tracked time on weekends'),
        },
        {
            key: 'lateNights',
            value: overwork.lateNights,
            label: t('regularly working after 9 pm'),
        },
    ];
    const max = Math.max(1, ...overwork.byTeam.map((team) => team.people));

    return (
        <div className="flex flex-col gap-5">
            <div className="grid grid-cols-1 gap-3 @min-[480px]:grid-cols-3">
                {tiles.map((tile) => (
                    <div
                        key={tile.key}
                        className="rounded-xl border border-border p-4"
                    >
                        <p className="text-2xl font-extrabold text-foreground tabular-nums">
                            {number(tile.value)}
                        </p>
                        <p className="text-[13px]/[18px] font-medium text-muted-foreground">
                            {tile.label}
                        </p>
                    </div>
                ))}
            </div>

            <div className="flex flex-col gap-3">
                <p className="text-[11px]/4 font-semibold tracking-[0.08em] text-muted-foreground uppercase">
                    {t('Where it concentrates · people with any signal')}
                </p>
                {overwork.byTeam.length === 0 ? (
                    <p className="text-sm font-medium text-muted-foreground">
                        {t('No overwork signals in this period.')}
                    </p>
                ) : (
                    overwork.byTeam.map((team) => (
                        <div
                            key={team.slug}
                            className="flex items-center gap-3 text-sm"
                        >
                            <span className="w-36 shrink-0 truncate font-medium text-foreground">
                                {team.name}
                            </span>
                            <div
                                className="h-1.5 flex-1 overflow-hidden rounded-full bg-muted"
                                aria-hidden="true"
                            >
                                <div
                                    className="h-full rounded-full bg-success"
                                    style={{
                                        width: `${(team.people / max) * 100}%`,
                                    }}
                                />
                            </div>
                            <span className="w-6 text-right font-semibold tabular-nums">
                                {number(team.people)}
                            </span>
                        </div>
                    ))
                )}
            </div>
        </div>
    );
}

export default function OverworkCard() {
    const { t } = useTranslation();

    return (
        <SectionCard
            title={t('Overwork signals')}
            subtitle={t('Checked week by week in the selected period')}
            slot="overwork"
            fallback={<TextSkeleton />}
        >
            <Signals />
        </SectionCard>
    );
}
