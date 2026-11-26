import { Link, usePage } from '@inertiajs/react';
import SectionCard, { SectionLink } from '@/components/dashboard/section-card';
import UserAvatar from '@/components/user-avatar';
import { formatDashboardDuration } from '@/lib/dashboard';
import { formatManualShare } from '@/lib/manual-time';
import type { CompanyDashboardPageProps } from '@/types/company-dashboard';
import { index as reportsIndex } from '@/routes/reports';

type Props = {
    readonly organization: string;
};

function manualTimeUrl(
    organization: string,
    window: CompanyDashboardPageProps['window'],
    filter: Record<string, string[]>,
): string {
    return reportsIndex.url(
        { organization },
        {
            query: {
                tab: 'manual-time',
                period: 'range',
                start: window.startDate,
                end: window.endDate,
                ...filter,
            },
        },
    );
}

export default function NeedsAttentionCard({ organization }: Props) {
    const { needsAttention, window, filters } =
        usePage<CompanyDashboardPageProps>().props;
    const total = needsAttention?.highManualTime.total ?? 0;
    const people = needsAttention?.highManualTime.people ?? [];

    return (
        <SectionCard
            title="Needs attention"
            subtitle="Items to review this period"
            slot="needsAttention"
            action={
                total > 0 ? (
                    <SectionLink
                        href={manualTimeUrl(
                            organization,
                            window,
                            filters.role === null
                                ? {}
                                : { team: [filters.role] },
                        )}
                    >
                        {total > people.length
                            ? `View all ${total}`
                            : 'View report'}
                    </SectionLink>
                ) : undefined
            }
        >
            {people.length === 0 ? (
                <p className="text-sm font-medium text-muted-foreground">
                    Nothing needs attention in this period.
                </p>
            ) : (
                <ul className="flex flex-col">
                    {people.map((person) => (
                        <li
                            key={person.userId}
                            className="border-t border-border first:border-t-0"
                        >
                            <Link
                                href={manualTimeUrl(organization, window, {
                                    person: [String(person.userId)],
                                })}
                                className="flex items-center gap-3 rounded-lg px-2 py-2.5 text-sm transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <UserAvatar user={person} size="sm" />
                                <span className="flex min-w-0 flex-1 flex-col">
                                    <span className="truncate font-semibold text-foreground">
                                        {person.name}
                                    </span>
                                    <span className="truncate text-[13px]/[18px] font-medium text-muted-foreground">
                                        High manual time
                                    </span>
                                </span>
                                <span className="flex flex-col items-end">
                                    <span className="font-semibold text-foreground tabular-nums">
                                        {formatManualShare(person.share)}
                                    </span>
                                    <span className="text-[13px]/[18px] font-medium text-muted-foreground tabular-nums">
                                        {formatDashboardDuration(
                                            person.manualSeconds,
                                        )}{' '}
                                        of{' '}
                                        {formatDashboardDuration(
                                            person.trackedSeconds,
                                        )}
                                    </span>
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </SectionCard>
    );
}
