import { Deferred, Head, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import PageHeader from '@/components/page-header';
import MyRequestsList, {
    MyRequestsSkeleton,
} from '@/components/time-off/my-requests-list';
import RequestTimeOffCard from '@/components/time-off/request-time-off-card';
import { WithdrawRequestDialog } from '@/components/time-off/time-off-dialogs';
import TimeOffTabs from '@/components/time-off/time-off-tabs';
import { Card } from '@/components/ui/card';
import { useTimeOffLabels } from '@/hooks/use-time-off-labels';
import { SECTION_CARD_CLASSES } from '@/lib/dashboard';
import { todayIn } from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import type { Organization } from '@/types';
import type { PtoRequestRow, TimeOffPageProps } from '@/types/time-off';

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function TimeOff({
    timezone,
    balances,
    expectedDaySeconds,
    bookedDays,
    approvalsCount,
    requests,
}: TimeOffPageProps) {
    const { t } = useTranslation();
    const labels = useTimeOffLabels();
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const organization = organizations.find(
        (candidate) => candidate.id === currentOrganizationId,
    );
    const today = todayIn(timezone);
    const [withdrawing, setWithdrawing] = useState<PtoRequestRow | null>(null);

    if (!organization) {
        return null;
    }

    const availableThisYear = balances?.available[today.slice(0, 4)];

    return (
        <>
            <Head title={t('Time off')} />

            <PageHeader
                title={t('Time off')}
                description={
                    expectedDaySeconds > 0
                        ? t('{{hours}} counts as one day.', {
                              hours: labels.hours(expectedDaySeconds),
                          })
                        : undefined
                }
                actions={
                    <TimeOffTabs
                        current="requests"
                        organization={organization.slug}
                        approvalsCount={approvalsCount}
                    />
                }
            />

            <div className="@container">
                <div className="grid grid-cols-1 items-start gap-4 @min-[680px]:grid-cols-[minmax(0,1fr)_minmax(0,1.55fr)]">
                    <RequestTimeOffCard
                        organization={organization.slug}
                        today={today}
                        balances={balances}
                        expectedDaySeconds={expectedDaySeconds}
                        bookedDays={bookedDays}
                    />

                    <Card className={cn(SECTION_CARD_CLASSES, 'gap-2')}>
                        <div className="grid gap-0.5">
                            <h2 className="text-base font-semibold text-foreground">
                                {t('My requests')}
                            </h2>
                            {availableThisYear !== undefined && (
                                <p
                                    className="text-sm font-medium text-muted-foreground"
                                    data-test="time-off-balance"
                                >
                                    {t('{{hours}} available', {
                                        hours: labels.hours(availableThisYear),
                                    })}
                                </p>
                            )}
                        </div>

                        <Deferred
                            data="requests"
                            fallback={<MyRequestsSkeleton />}
                        >
                            <MyRequestsList
                                requests={requests ?? []}
                                onWithdraw={setWithdrawing}
                            />
                        </Deferred>
                    </Card>
                </div>
            </div>

            <WithdrawRequestDialog
                organization={organization.slug}
                row={withdrawing}
                onClose={() => setWithdrawing(null)}
            />
        </>
    );
}
