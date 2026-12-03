import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import PageTabs from '@/components/page-tabs';
import {
    admin as adminDashboard,
    company as companyDashboard,
    index as userDashboard,
    team as teamDashboard,
} from '@/routes/dashboard';

export type DashboardKind = 'company' | 'admin' | 'user' | 'team';

type Props = {
    readonly current: DashboardKind;
    readonly organization: string;
    readonly query?: Readonly<Record<string, string>>;
};

export default function DashboardSwitcher({
    current,
    organization,
    query = {},
}: Props) {
    const { t } = useTranslation();
    const { can } = usePage().props;

    const options: readonly {
        kind: DashboardKind;
        labelKey: string;
        allowed: boolean;
        href: string;
    }[] = [
        {
            kind: 'company',
            labelKey: 'Company',
            allowed: can.organization.viewCompanyInsights,
            href: companyDashboard.url({ organization }),
        },
        {
            kind: 'admin',
            labelKey: 'Admin',
            allowed: can.organization.viewAdminDashboard,
            href: adminDashboard.url({ organization }),
        },
        {
            kind: 'user',
            labelKey: 'User',
            allowed: can.organization.viewUserDashboard,
            href: userDashboard.url({ organization }, { query }),
        },
        {
            kind: 'team',
            labelKey: 'Team',
            allowed: can.organization.viewTeamDashboard,
            href: teamDashboard.url({ organization }, { query }),
        },
    ];

    return (
        <PageTabs
            label={t('Dashboard')}
            tabs={options
                .filter((option) => option.allowed)
                .map(({ kind, labelKey, href }) => ({
                    key: kind,
                    label: t(labelKey),
                    href,
                }))}
            current={current}
        />
    );
}
