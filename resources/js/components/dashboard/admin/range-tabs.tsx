import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import type { DashboardRange } from '@/types/admin-dashboard';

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
        <Tabs
            value={String(range)}
            onValueChange={(value) =>
                onRangeChange(Number(value) as DashboardRange)
            }
        >
            <TabsList className={className}>
                {RANGES.map(({ value, label }) => (
                    <TabsTrigger key={value} value={String(value)}>
                        {label}
                    </TabsTrigger>
                ))}
            </TabsList>
        </Tabs>
    );
}
