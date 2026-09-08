import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import DashboardWidget from '@/components/dashboard-widget';
import { Card } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';

type DashboardStatCardProps = {
    readonly icon: LucideIcon;
    readonly label: string;
    readonly slot: string;
    readonly children: ReactNode;
    readonly highlighted?: boolean;
};

export default function DashboardStatCard({
    icon: Icon,
    label,
    slot,
    children,
    highlighted = false,
}: DashboardStatCardProps) {
    return (
        <Card
            className={cn(
                'gap-3 rounded-xl p-5',
                highlighted &&
                    // bg-indigo-700 is the Chronos "brand-solid" token, which is the same
                    // hex in light and dark mode — no dark: variant needed here.
                    'border-transparent bg-indigo-700 text-white',
            )}
        >
            <div className="flex w-full items-center justify-between">
                <p
                    className={cn(
                        'text-xs font-semibold tracking-[0.3px]',
                        highlighted ? 'text-indigo-100' : 'text-slate-400',
                    )}
                >
                    {label}
                </p>
                <Icon
                    className={cn(
                        'size-6 shrink-0',
                        highlighted
                            ? 'text-white'
                            : // #816edd (indigo-400) is used as a fixed accent hex elsewhere
                              // in the Chronos ramp (the bg-brand-tint family) regardless of
                              // mode — no dark: variant needed here either.
                              'text-indigo-400',
                    )}
                    strokeWidth={1.5}
                />
            </div>

            <DashboardWidget
                slot={slot}
                fallback={
                    <div className="flex w-full flex-col gap-2">
                        <Skeleton
                            className={cn(
                                'h-8 w-20',
                                highlighted && 'bg-white/20',
                            )}
                        />
                        <Skeleton
                            className={cn(
                                'h-3 w-28',
                                highlighted && 'bg-white/20',
                            )}
                        />
                    </div>
                }
            >
                {children}
            </DashboardWidget>
        </Card>
    );
}
