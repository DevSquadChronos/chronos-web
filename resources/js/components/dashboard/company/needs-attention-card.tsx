import { Link, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import SectionCard, { SectionLink } from '@/components/dashboard/section-card';
import UserAvatar from '@/components/user-avatar';
import { useFormat } from '@/lib/format';
import { formatManualShare } from '@/lib/manual-time';
import { index as reportsIndex } from '@/routes/reports';
import type { CompanyDashboardPageProps } from '@/types/company-dashboard';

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
    const { t } = useTranslation();
    const { duration, locale } = useFormat();
    const { needsAttention, window, filters } =
        usePage<CompanyDashboardPageProps>().props;
    const total = needsAttention?.highManualTime.total ?? 0;
    const people = needsAttention?.highManualTime.people ?? [];

    return (
        <SectionCard
            title={t('Needs attention')}
            subtitle={t('Items to review this period')}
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
                            ? t('View all {{total}}', { total })
                            : t('View report')}
                    </SectionLink>
                ) : undefined
            }
        >
            {people.length === 0 ? (
                <p className="text-sm font-medium text-muted-foreground">
                    {t('Nothing needs attention in this period.')}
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
                                        {t('High manual time')}
                                    </span>
                                </span>
                                <span className="flex flex-col items-end">
                                    <span className="font-semibold text-foreground tabular-nums">
                                        {formatManualShare(
                                            person.share,
                                            locale,
                                        )}
                                    </span>
                                    <span className="text-[13px]/[18px] font-medium text-muted-foreground tabular-nums">
                                        {t('{{manual}} of {{tracked}}', {
                                            manual: duration(
                                                person.manualSeconds,
                                            ),
                                            tracked: duration(
                                                person.trackedSeconds,
                                            ),
                                        })}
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
