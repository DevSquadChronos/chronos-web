import { usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import ItemUsersSheet from '@/components/dashboard/company/item-users-sheet';
import SectionCard, { TextSkeleton } from '@/components/dashboard/section-card';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { formatHoursMinutes } from '@/lib/dashboard';
import type { CompanyDashboardPageProps } from '@/types/company-dashboard';
import { users as manualTimeUsers } from '@/routes/dashboard/company/manual-time';
import { index as reports } from '@/routes/reports';

type Props = {
    readonly organization: string;
    readonly query: Record<string, string>;
    readonly reportsQuery: Record<string, string>;
};

function ManualTime({ organization, query, reportsQuery }: Props) {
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
                            {manualTime.people}
                        </p>
                        <p className="text-[13px]/[18px] font-medium text-muted-foreground">
                            people with manually adjusted time
                        </p>
                        {manualTime.totalSeconds > 0 && (
                            <p className="mt-1 text-[11px]/4 font-semibold tracking-[0.08em] text-muted-foreground uppercase">
                                {formatHoursMinutes(manualTime.totalSeconds)}{' '}
                                total
                            </p>
                        )}
                    </button>
                </TooltipTrigger>
                <TooltipContent className="max-w-xs">
                    People who manually added or adjusted tracked time in this
                    period. Click to see who.
                </TooltipContent>
            </Tooltip>

            {open && (
                <ItemUsersSheet
                    fetchUrl={manualTimeUsers.url({ organization }, { query })}
                    title="People to check"
                    subtitle="manually adjusted time"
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
    return (
        <SectionCard
            title="Manual time"
            subtitle="Time added or adjusted by hand in the selected period"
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
