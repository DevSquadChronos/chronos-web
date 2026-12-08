import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import type { PageTab } from '@/components/page-tabs';
import PageTabs from '@/components/page-tabs';
import { index as timeOffIndex } from '@/routes/timeOff';
import { index as timeOffApprovalsIndex } from '@/routes/timeOff/approvals';

type Props = {
    readonly current: 'requests' | 'approvals';
    readonly organization: string;
};

export default function TimeOffTabs({ current, organization }: Props) {
    const { t } = useTranslation();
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
            label: t('Approvals'),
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
