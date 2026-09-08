import {
    Bar,
    BarChart,
    CartesianGrid,
    LabelList,
    XAxis,
    YAxis,
} from 'recharts';
import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import type { ChartConfig } from '@/components/ui/chart';
import { formatHours, truncateProjectLabel } from '@/lib/time-by-project';
import type { TimeByProjectPayload } from '@/types/dashboard';

type TimeByProjectAllChartProps = {
    readonly data: TimeByProjectPayload;
};

const ROW_HEIGHT = 32;

const chartConfig: ChartConfig = {
    hours: {
        label: 'Hours',
        color: 'var(--chart-3)',
    },
    label: {
        color: 'var(--background)',
    },
};

export default function TimeByProjectAllChart({
    data,
}: TimeByProjectAllChartProps) {
    return (
        <ChartContainer
            config={chartConfig}
            style={{ height: Math.max(data.length * ROW_HEIGHT, 120) }}
            className="w-full"
        >
            <BarChart
                accessibilityLayer
                data={data}
                layout="vertical"
                margin={{ right: 48 }}
            >
                <CartesianGrid horizontal={false} />
                <YAxis
                    dataKey="label"
                    type="category"
                    tickLine={false}
                    axisLine={false}
                    hide
                />
                <XAxis dataKey="hours" type="number" hide />
                <ChartTooltip
                    content={
                        <ChartTooltipContent
                            hideLabel
                            formatter={(value, _name, item) => (
                                <div className="flex flex-1 justify-between gap-4">
                                    <span className="text-muted-foreground">
                                        {
                                            (
                                                item.payload as (typeof data)[number]
                                            ).label
                                        }
                                    </span>
                                    <span className="font-mono font-medium text-foreground tabular-nums">
                                        {formatHours(value as number)} ·{' '}
                                        {
                                            (
                                                item.payload as (typeof data)[number]
                                            ).percentage
                                        }
                                        %
                                    </span>
                                </div>
                            )}
                        />
                    }
                />
                <Bar dataKey="hours" fill="var(--color-hours)" radius={4}>
                    <LabelList
                        dataKey="label"
                        position="insideLeft"
                        offset={8}
                        className="fill-(--color-label)"
                        fontSize={12}
                        formatter={(value: unknown) =>
                            truncateProjectLabel(String(value))
                        }
                    />
                    <LabelList
                        dataKey="hours"
                        position="right"
                        offset={8}
                        className="fill-foreground"
                        fontSize={12}
                        formatter={(value: unknown) =>
                            formatHours(Number(value))
                        }
                    />
                </Bar>
            </BarChart>
        </ChartContainer>
    );
}
