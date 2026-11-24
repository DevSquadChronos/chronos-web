import { useTranslation } from 'react-i18next';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import type { DashboardRange } from '@/types/admin-dashboard';

const RANGES: readonly {
    value: DashboardRange;
    labelKey: string;
}[] = [
    { value: 7, labelKey: 'dashboard.admin.rangeDays' },
    { value: 14, labelKey: 'dashboard.admin.rangeDays' },
    { value: 30, labelKey: 'dashboard.admin.rangeDays' },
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
    const { t } = useTranslation();

    return (
        <Tabs
            value={String(range)}
            onValueChange={(value) =>
                onRangeChange(Number(value) as DashboardRange)
            }
        >
            <TabsList className={className}>
                {RANGES.map(({ value, labelKey }) => (
                    <TabsTrigger key={value} value={String(value)}>
                        {t(labelKey, { count: value })}
                    </TabsTrigger>
                ))}
            </TabsList>
        </Tabs>
    );
}
