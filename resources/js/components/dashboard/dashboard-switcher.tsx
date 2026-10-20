import { Link, usePage } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import {
    index as userDashboard,
    team as teamDashboard,
} from '@/routes/dashboard';

export type DashboardKind = 'user' | 'team';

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

    if (!canSwitch) {
        return null;
    }

    return (
        <nav
            aria-label="Dashboard"
            className="flex h-[42px] shrink-0 items-center gap-0.5 rounded-2xl border border-dash-border-strong bg-dash-surface p-1"
        >
            {OPTIONS.map((option) => {
                const isCurrent = option.kind === current;

                return (
                    <Link
                        key={option.kind}
                        href={href(option.kind)}
                        aria-current={isCurrent ? 'page' : undefined}
                        className={cn(
                            'flex h-8 items-center rounded-lg px-3.5 text-[13px]/[18px] transition-colors focus-visible:ring-2 focus-visible:ring-dash-focus focus-visible:outline-none',
                            isCurrent
                                ? 'bg-dash-tint font-semibold text-dash-brand-text'
                                : 'font-medium text-dash-text-3 hover:text-dash-text',
                        )}
                    >
                        {option.label}
                    </Link>
                );
            })}
        </nav>
    );
}
