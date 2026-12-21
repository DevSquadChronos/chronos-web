import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import type { PageTab } from '@/components/page-tabs';
import PageTabs from '@/components/page-tabs';
import { useFormat } from '@/lib/format';
import { index as timeOffIndex } from '@/routes/timeOff';
import { index as timeOffApprovalsIndex } from '@/routes/timeOff/approvals';

type Props = {
    readonly current: 'requests' | 'approvals';
    readonly organization: string;
    /** Requests waiting on the viewer, shown on the Requests tab. */
    readonly approvalsCount: number | null;
};

export default function TimeOffTabs({
    current,
    organization,
    approvalsCount,
}: Props) {
    const { t } = useTranslation();
    const { number } = useFormat();
    const { can } = usePage().props;

    const tabs: readonly (PageTab & { allowed: boolean })[] = [
        {
            key: 'requests',
            label: t('My requests'),
            allowed: can.organization.requestTimeOff,
            href: timeOffIndex.url({ organization }),
        },
        {
            key: 'approvals',
            label:
                approvalsCount === null
                    ? t('Requests')
                    : t('Requests · {{total}}', {
                          total: number(approvalsCount),
                      }),
            allowed: can.organization.approveTimeOff,
            href: timeOffApprovalsIndex.url({ organization }),
        },
    ];

    return (
        <PageTabs
            label={t('Time off')}
            tabs={tabs.filter((tab) => tab.allowed)}
            current={current}
        />
    );
}
