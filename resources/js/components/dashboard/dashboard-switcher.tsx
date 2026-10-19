import { Link } from '@inertiajs/react';
import { CheckIcon, ChevronDownIcon } from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import {
    index as userDashboard,
    team as teamDashboard,
} from '@/routes/dashboard';

type DashboardKind = 'user' | 'team';

const TITLES: Record<DashboardKind, string> = {
    user: 'User dashboard',
    team: 'Team dashboard',
};

type Props = {
    readonly current: DashboardKind;
    readonly canViewTeam: boolean;
    readonly organization: string;
    readonly className?: string;
};

export default function DashboardSwitcher({
    current,
    canViewTeam,
    organization,
    className = 'text-2xl font-bold',
}: Props) {
    if (!canViewTeam) {
        return <h1 className={className}>{TITLES[current]}</h1>;
    }

    const options = [
        { kind: 'user', href: userDashboard({ organization }) },
        { kind: 'team', href: teamDashboard({ organization }) },
    ] as const;

    return (
        <h1 className={className}>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <button
                        type="button"
                        className="flex items-center gap-2 rounded-md focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none dark:focus-visible:ring-indigo-400"
                    >
                        {TITLES[current]}
                        <ChevronDownIcon className="size-5 text-slate-400 dark:text-slate-500" />
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start" className="min-w-48">
                    {options.map((option) => (
                        <DropdownMenuItem key={option.kind} asChild>
                            <Link href={option.href}>
                                <CheckIcon
                                    className={cn(
                                        'size-4',
                                        option.kind === current
                                            ? 'opacity-100'
                                            : 'opacity-0',
                                    )}
                                />
                                {TITLES[option.kind]}
                            </Link>
                        </DropdownMenuItem>
                    ))}
                </DropdownMenuContent>
            </DropdownMenu>
        </h1>
    );
}
