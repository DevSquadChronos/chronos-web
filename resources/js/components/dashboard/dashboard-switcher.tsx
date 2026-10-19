import { Link, usePage } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import {
    index as userDashboard,
    team as teamDashboard,
} from '@/routes/dashboard';

export type DashboardKind = 'user' | 'team';

const TITLES: Record<DashboardKind, string> = {
    user: 'User dashboard',
    team: 'Team dashboard',
};

const OPTIONS: readonly { kind: DashboardKind; label: string }[] = [
    { kind: 'user', label: 'User' },
    { kind: 'team', label: 'Team' },
];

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
    const canSwitch =
        can.organization.viewUserDashboard &&
        can.organization.viewTeamDashboard;

    const href = (kind: DashboardKind) =>
        kind === 'user'
            ? userDashboard.url({ organization }, { query })
            : teamDashboard.url({ organization }, { query });

    return (
        <>
            {canSwitch ? (
                <nav
                    aria-label="Dashboard"
                    className="flex h-9 shrink-0 items-center gap-1 rounded-lg border border-slate-200 bg-white p-1 dark:border-transparent dark:bg-muted"
                >
                    {OPTIONS.map((option) => {
                        const isCurrent = option.kind === current;

                        return (
                            <Link
                                key={option.kind}
                                href={href(option.kind)}
                                aria-current={isCurrent ? 'page' : undefined}
                                className={cn(
                                    'rounded-md px-2.5 py-1 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none dark:focus-visible:ring-indigo-400',
                                    isCurrent
                                        ? 'bg-indigo-100 text-indigo-700 dark:bg-muted-foreground/25 dark:text-foreground'
                                        : 'text-slate-500 hover:bg-accent/60 hover:text-foreground dark:text-muted-foreground',
                                )}
                            >
                                {option.label}
                            </Link>
                        );
                    })}
                </nav>
            ) : null}
            <h1 className="shrink-0 text-lg font-semibold whitespace-nowrap">
                {TITLES[current]}
            </h1>
        </>
    );
}
