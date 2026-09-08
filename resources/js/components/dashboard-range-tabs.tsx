import { Tabs as TabsPrimitive } from 'radix-ui';
import { cn } from '@/lib/utils';
import type { DashboardRange } from '@/types/dashboard';

const RANGES: readonly { value: DashboardRange; label: string }[] = [
    { value: 7, label: '7d' },
    { value: 14, label: '14d' },
    { value: 30, label: '30d' },
];

type DashboardRangeTabsProps = {
    readonly range: DashboardRange;
    readonly onRangeChange: (range: DashboardRange) => void;
    readonly className?: string;
};

export default function DashboardRangeTabs({
    range,
    onRangeChange,
    className,
}: DashboardRangeTabsProps) {
    return (
        <TabsPrimitive.Root
            value={String(range)}
            onValueChange={(value) =>
                onRangeChange(Number(value) as DashboardRange)
            }
        >
            <TabsPrimitive.List
                className={cn(
                    'flex items-center gap-1 rounded-lg bg-card p-1 shadow-xs',
                    className,
                )}
            >
                {RANGES.map(({ value, label }) => (
                    <TabsPrimitive.Trigger
                        key={value}
                        value={String(value)}
                        className={cn(
                            'flex-1 rounded-md px-4 py-1.5 text-sm font-medium whitespace-nowrap text-slate-500 transition-colors',
                            'hover:bg-muted/60 hover:text-foreground',
                            'focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-1 focus-visible:outline-ring',
                            'dark:text-slate-400',
                            // bg-indigo-700 is the Chronos "brand-solid" token, the same hex in
                            // light and dark mode — no dark: variant needed for the active fill.
                            'data-[state=active]:border data-[state=active]:border-slate-900/5 data-[state=active]:bg-indigo-700 data-[state=active]:text-white data-[state=active]:hover:bg-indigo-700 dark:data-[state=active]:border-white/5',
                        )}
                    >
                        {label}
                    </TabsPrimitive.Trigger>
                ))}
            </TabsPrimitive.List>
        </TabsPrimitive.Root>
    );
}
