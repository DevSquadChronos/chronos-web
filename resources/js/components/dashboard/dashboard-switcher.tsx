import { Link, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';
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
            labelKey: 'dashboard.switcher.company',
            allowed: can.organization.viewCompanyInsights,
            href: companyDashboard.url({ organization }),
        },
        {
            kind: 'admin',
            labelKey: 'dashboard.switcher.admin',
            allowed: can.organization.viewAdminDashboard,
            href: adminDashboard.url({ organization }),
        },
        {
            kind: 'user',
            labelKey: 'dashboard.switcher.user',
            allowed: can.organization.viewUserDashboard,
            href: userDashboard.url({ organization }, { query }),
        },
        {
            kind: 'team',
            labelKey: 'dashboard.switcher.team',
            allowed: can.organization.viewTeamDashboard,
            href: teamDashboard.url({ organization }, { query }),
        },
    ];

    const allowed = options.filter((option) => option.allowed);

    if (allowed.length < 2) {
        return null;
    }

    return (
        <nav
            aria-label={t('dashboard.switcher.label')}
            className="flex h-7 w-fit shrink-0 items-center gap-0.5 rounded-lg border border-input bg-card p-0.5"
        >
            {allowed.map((option) => {
                const isCurrent = option.kind === current;

                return (
                    <Link
                        key={option.kind}
                        href={option.href}
                        aria-current={isCurrent ? 'page' : undefined}
                        className={cn(
                            'flex h-[22px] items-center rounded-md px-2 text-xs/4 transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                            isCurrent
                                ? 'bg-accent font-semibold text-brand'
                                : 'font-medium text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {t(option.labelKey)}
                    </Link>
                );
            })}
        </nav>
    );
}
