import { Link, usePage } from '@inertiajs/react';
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
    const { can } = usePage().props;

    const options: readonly {
        kind: DashboardKind;
        label: string;
        allowed: boolean;
        href: string;
    }[] = [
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

    const allowed = options.filter((option) => option.allowed);

    if (allowed.length < 2) {
        return null;
    }

    return (
        <nav
            aria-label="Dashboard"
            className="flex h-[42px] w-fit shrink-0 items-center gap-0.5 rounded-2xl border border-input bg-card p-1"
        >
            {allowed.map((option) => {
                const isCurrent = option.kind === current;

                return (
                    <Link
                        key={option.kind}
                        href={option.href}
                        aria-current={isCurrent ? 'page' : undefined}
                        className={cn(
                            'flex h-8 items-center rounded-lg px-3.5 text-[13px]/[18px] transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                            isCurrent
                                ? 'bg-accent font-semibold text-brand'
                                : 'font-medium text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {option.label}
                    </Link>
                );
            })}
        </nav>
    );
}
