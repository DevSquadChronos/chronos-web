import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';

export type PageTab = {
    readonly key: string;
    readonly label: string;
    readonly href: string;
};

type Props = {
    readonly label: string;
    readonly tabs: readonly PageTab[];
    readonly current: string;
};

export default function PageTabs({ label, tabs, current }: Props) {
    if (tabs.length < 2) {
        return null;
    }

    return (
        <nav
            aria-label={label}
            className="flex h-7 w-fit shrink-0 items-center gap-0.5 rounded-lg border border-input bg-card p-0.5"
        >
            {tabs.map((tab) => {
                const isCurrent = tab.key === current;

                return (
                    <Link
                        key={tab.key}
                        href={tab.href}
                        aria-current={isCurrent ? 'page' : undefined}
                        className={cn(
                            'flex h-[22px] items-center rounded-md px-2 text-xs/4 transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                            isCurrent
                                ? 'bg-accent font-semibold text-brand'
                                : 'font-medium text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {tab.label}
                    </Link>
                );
            })}
        </nav>
    );
}
