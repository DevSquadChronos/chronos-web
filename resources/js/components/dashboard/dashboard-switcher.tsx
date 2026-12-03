import { usePage } from '@inertiajs/react';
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
    const { can } = usePage().props;

    const options: readonly {
        kind: DashboardKind;
        label: string;
        allowed: boolean;
        href: string;
    }[] = [
        {
            kind: 'admin',
            label: 'Admin',
            allowed: can.organization.viewAdminDashboard,
            href: adminDashboard.url({ organization }),
        },
        {
            kind: 'company',
            label: 'Company',
            allowed: can.organization.viewCompanyInsights,
            href: companyDashboard.url({ organization }),
        },
        {
            kind: 'user',
            label: 'User',
            allowed: can.organization.viewUserDashboard,
            href: userDashboard.url({ organization }, { query }),
        },
        {
            kind: 'team',
            label: 'Team',
            allowed: can.organization.viewTeamDashboard,
            href: teamDashboard.url({ organization }, { query }),
        },
    ];

    return (
        <PageTabs
            label="Dashboard"
            tabs={options
                .filter((option) => option.allowed)
                .map(({ kind, label, href }) => ({ key: kind, label, href }))}
            current={current}
        />
    );
}
