import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import type { ReportPeriod } from '@/types/reports';

const PERIOD_TRIGGER_CLASSES =
    'h-8 flex-none rounded-lg px-3.5 py-0 text-[13px]/[18px] font-medium text-muted-foreground hover:bg-transparent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none dark:text-muted-foreground dark:hover:text-foreground data-[state=active]:bg-segment data-[state=active]:font-semibold data-[state=active]:text-white data-[state=active]:hover:text-white dark:data-[state=active]:bg-segment dark:data-[state=active]:text-white dark:data-[state=active]:hover:text-white aria-selected:bg-segment aria-selected:font-semibold aria-selected:text-white aria-selected:hover:text-white dark:aria-selected:bg-segment dark:aria-selected:text-white dark:aria-selected:hover:text-white';

export const REPORT_PERIOD_OPTIONS: readonly {
    value: ReportPeriod;
    label: string;
}[] = [
    { value: 'yesterday', label: 'Yesterday' },
    { value: 'this-week', label: 'This week' },
    { value: 'last-week', label: 'Last week' },
    { value: 'this-month', label: 'This month' },
];

type Props = {
    readonly period: ReportPeriod;
    readonly onChange: (period: ReportPeriod) => void;
};

export default function ReportPeriodTabs({ period, onChange }: Props) {
    return (
        <Tabs
            value={period}
            onValueChange={(value) => {
                if (value !== period) {
                    onChange(value as ReportPeriod);
                }
            }}
            className="max-w-full"
        >
            <TabsList
                aria-label="Report period"
                className="h-[42px]! gap-0.5 overflow-y-hidden rounded-2xl border border-input bg-card p-1 dark:border-input dark:bg-card"
            >
                {REPORT_PERIOD_OPTIONS.map((option) => (
                    <TabsTrigger
                        key={option.value}
                        value={option.value}
                        className={PERIOD_TRIGGER_CLASSES}
                    >
                        {option.label}
                    </TabsTrigger>
                ))}
            </TabsList>
        </Tabs>
    );
}
