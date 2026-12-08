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
import { users as manualTimeUsers } from '@/routes/dashboard/company/manual-time';
import { index as reports } from '@/routes/reports';
import type { CompanyDashboardPageProps } from '@/types/company-dashboard';

type Props = {
    readonly organization: string;
    readonly query: Record<string, string>;
    readonly reportsQuery: Record<string, string>;
};

function ManualTime({ organization, query, reportsQuery }: Props) {
    const { t } = useTranslation();
    const { duration, number } = useFormat();
    const { manualTime } = usePage<CompanyDashboardPageProps>().props;
    const [open, setOpen] = useState(false);

    if (manualTime === undefined) {
        return null;
    }

    return (
        <div className="flex flex-col gap-4">
            <Tooltip>
                <TooltipTrigger asChild>
                    <button
                        type="button"
                        onClick={() => setOpen(true)}
                        className="group relative rounded-xl border border-border p-4 pr-10 text-left transition hover:border-foreground/25 hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <ChevronRight
                            className="absolute top-4 right-4 size-4 text-muted-foreground transition group-hover:translate-x-0.5 group-hover:text-foreground"
                            aria-hidden="true"
                        />
                        <p className="text-2xl font-extrabold text-foreground tabular-nums">
                            {number(manualTime.people)}
                        </p>
                        <p className="text-[13px]/[18px] font-medium text-muted-foreground">
                            {t('people with manually adjusted time', {
                                count: manualTime.people,
                            })}
                        </p>
                        {manualTime.totalSeconds > 0 && (
                            <p className="mt-1 text-[11px]/4 font-semibold tracking-[0.08em] text-muted-foreground uppercase">
                                {t('{{duration}} total', {
                                    duration: duration(
                                        manualTime.totalSeconds,
                                        'full',
                                    ),
                                })}
                            </p>
                        )}
                    </button>
                </TooltipTrigger>
                <TooltipContent className="max-w-xs">
                    {t(
                        'People who manually added or adjusted tracked time in this period. Click to see who.',
                    )}
                </TooltipContent>
            </Tooltip>

            {open && (
                <ItemUsersSheet
                    fetchUrl={manualTimeUsers.url({ organization }, { query })}
                    title={t('People to check')}
                    subtitle={t('manually adjusted time')}
                    linkFor={(id) =>
                        reports.url(
                            { organization },
                            {
                                query: {
                                    ...reportsQuery,
                                    tab: 'manual-time',
                                    person: [String(id)],
                                },
                            },
                        )
                    }
                    onClose={() => setOpen(false)}
                />
            )}
        </div>
    );
}

export default function ManualTimeCard({
    organization,
    query,
    reportsQuery,
}: Props) {
    const { t } = useTranslation();

    return (
        <SectionCard
            title={t('Manual time')}
            subtitle={t(
                'Time added or adjusted by hand in the selected period',
            )}
            slot="manualTime"
            fallback={<TextSkeleton />}
        >
            <ManualTime
                organization={organization}
                query={query}
                reportsQuery={reportsQuery}
            />
        </SectionCard>
    );
}
