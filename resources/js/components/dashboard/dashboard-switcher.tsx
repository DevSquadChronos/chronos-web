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

type Option = {
    readonly kind: DashboardKind;
    readonly label: string;
    readonly allowed: boolean;
    readonly href: string;
};

export default function DashboardSwitcher({
    current,
    organization,
    query = {},
}: Props) {
    const { can } = usePage().props;

    const options: readonly Option[] = [
        {
            kind: 'company',
            label: 'Company',
            allowed: can.organization.viewCompanyInsights,
            href: companyDashboard.url({ organization }),
        },
        {
            kind: 'admin',
            label: 'Admin',
            allowed: can.organization.viewAdminDashboard,
            href: adminDashboard.url({ organization }),
        },
        {
            kind: 'team',
            label: 'Team',
            allowed: can.organization.viewTeamDashboard,
            href: teamDashboard.url({ organization }, { query }),
        },
        {
            kind: 'user',
            label: 'User',
            allowed: can.organization.viewUserDashboard,
            href: userDashboard.url({ organization }, { query }),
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
