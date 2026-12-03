import { usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import ItemUsersSheet from '@/components/dashboard/company/item-users-sheet';
import SectionCard, { TextSkeleton } from '@/components/dashboard/section-card';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useFormat } from '@/lib/format';
import { users as overworkUsers } from '@/routes/dashboard/company/overwork';
import { index as reports } from '@/routes/reports';
import type {
    CompanyDashboardPageProps,
    OverworkSignalKey,
} from '@/types/company-dashboard';

type OverworkTile = {
    key: OverworkSignalKey;
    value: number;
    label: string;
    summary: string;
};

type Props = {
    readonly organization: string;
    readonly query: Record<string, string>;
    readonly reportsQuery: Record<string, string>;
};

function Signals({ organization, query, reportsQuery }: Props) {
    const { t } = useTranslation();
    const { number } = useFormat();
    const { overwork } = usePage<CompanyDashboardPageProps>().props;
    const [openSignal, setOpenSignal] = useState<OverworkTile | null>(null);

    if (overwork === undefined) {
        return null;
    }

    const tiles: OverworkTile[] = [
        {
            key: 'over45h',
            value: overwork.over45h,
            label: t('people over 45h in a week', {
                count: overwork.over45h,
            }),
            summary: t(
                'People whose tracked time passed 45 hours in at least one week of this period. Click to see who.',
            ),
        },
        {
            key: 'weekends',
            value: overwork.weekends,
            label: t('tracked time on weekends'),
            summary: t(
                'People who tracked time on a Saturday or Sunday in their own timezone. Click to see who.',
            ),
        },
        {
            key: 'lateNights',
            value: overwork.lateNights,
            label: t('regularly working after 9 pm'),
            summary: t(
                'People who worked after 9 pm on three or more days in the same week. Click to see who.',
            ),
        },
    ];
    const max = Math.max(1, ...overwork.byTeam.map((team) => team.people));

    return (
        <div className="flex flex-col gap-5">
            <div className="grid grid-cols-1 gap-3 @min-[480px]:grid-cols-3">
                {tiles.map((tile) => (
                    <Tooltip key={tile.key}>
                        <TooltipTrigger asChild>
                            <button
                                type="button"
                                onClick={() => setOpenSignal(tile)}
                                className="group relative rounded-xl border border-border p-4 pr-10 text-left transition hover:border-foreground/25 hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <ChevronRight
                                    className="absolute top-4 right-4 size-4 text-muted-foreground transition group-hover:translate-x-0.5 group-hover:text-foreground"
                                    aria-hidden="true"
                                />
                                <p className="text-2xl font-extrabold text-foreground tabular-nums">
                                    {number(tile.value)}
                                </p>
                                <p className="text-[13px]/[18px] font-medium text-muted-foreground">
                                    {tile.label}
                                </p>
                            </button>
                        </TooltipTrigger>
                        <TooltipContent className="max-w-xs">
                            {tile.summary}
                        </TooltipContent>
                    </Tooltip>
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

            {openSignal !== null && (
                <ItemUsersSheet
                    key={openSignal.key}
                    fetchUrl={overworkUsers.url(
                        { organization, signal: openSignal.key },
                        { query },
                    )}
                    title={t('People to check')}
                    subtitle={openSignal.label}
                    linkFor={(id) =>
                        reports.url(
                            { organization },
                            {
                                query: {
                                    ...reportsQuery,
                                    tab: 'activity-baseline',
                                    person: [String(id)],
                                },
                            },
                        )
                    }
                    onClose={() => setOpenSignal(null)}
                />
            )}
        </div>
    );
}

export default function OverworkCard({
    organization,
    query,
    reportsQuery,
}: Props) {
    const { t } = useTranslation();

    return (
        <SectionCard
            title={t('Overwork signals')}
            subtitle={t('Checked week by week in the selected period')}
            slot="overwork"
            fallback={<TextSkeleton />}
        >
            <Signals
                organization={organization}
                query={query}
                reportsQuery={reportsQuery}
            />
        </SectionCard>
    );
}
