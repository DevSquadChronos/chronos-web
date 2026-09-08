import { usePage } from '@inertiajs/react';
import { Bar, BarChart, CartesianGrid, XAxis, YAxis } from 'recharts';
import DashboardWidget from '@/components/dashboard-widget';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import type { ChartConfig } from '@/components/ui/chart';
import { Skeleton } from '@/components/ui/skeleton';
import type { HoursPerDayPayload } from '@/types/dashboard';

type PageProps = {
    hoursPerDay: HoursPerDayPayload;
};

type HoursPerDayChartProps = {
    readonly title: string;
};

const MONTH_ABBREVIATIONS = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
];

const chartConfig = {
    hours: {
        label: 'Hours',
        color: 'var(--chart-3)',
    },
} satisfies ChartConfig;

function parseIsoDate(date: string): Date {
    const [year, month, day] = date.split('-').map(Number);

    return new Date(year, month - 1, day);
}

function formatShortLabel(date: string): string {
    const parsed = parseIsoDate(date);

    return `${MONTH_ABBREVIATIONS[parsed.getMonth()]} ${parsed.getDate()}`;
}

function formatFullLabel(date: string): string {
    const parsed = parseIsoDate(date);

    return `${MONTH_ABBREVIATIONS[parsed.getMonth()]} ${parsed.getDate()}, ${parsed.getFullYear()}`;
}

function formatHours(hours: number): string {
    return `${hours.toFixed(1)}h`;
}

function labelInterval(pointCount: number): number {
    return pointCount <= 14 ? 0 : Math.ceil(pointCount / 8) - 1;
}

function HoursPerDayBars() {
    const { hoursPerDay } = usePage<PageProps>().props;

    return (
        <ChartContainer config={chartConfig} className="h-full min-h-40 w-full">
            <BarChart accessibilityLayer data={hoursPerDay}>
                <CartesianGrid vertical={false} />
                <XAxis
                    dataKey="date"
                    tickLine={false}
                    tickMargin={10}
                    axisLine={false}
                    interval={labelInterval(hoursPerDay.length)}
                    tickFormatter={formatShortLabel}
                />
                <YAxis
                    tickLine={false}
                    axisLine={false}
                    tickMargin={8}
                    allowDecimals={false}
                    tickFormatter={(value: number) => `${value}h`}
                />
                <ChartTooltip
                    content={
                        <ChartTooltipContent
                            labelFormatter={(_, payload) =>
                                formatFullLabel(payload[0]?.payload.date)
                            }
                            formatter={(value) => (
                                <span className="font-mono font-medium text-foreground tabular-nums">
                                    {formatHours(value as number)}
                                </span>
                            )}
                        />
                    }
                />
                <Bar dataKey="hours" fill="var(--color-hours)" radius={4} />
            </BarChart>
        </ChartContainer>
    );
}

export default function HoursPerDayChart({ title }: HoursPerDayChartProps) {
    return (
        <Card className="flex-1">
            <CardHeader>
                <CardTitle>{title}</CardTitle>
            </CardHeader>

            <CardContent className="flex flex-1 flex-col">
                <DashboardWidget
                    slot="hoursPerDay"
                    fallback={
                        <div className="flex h-full min-h-40 flex-1 items-end gap-1">
                            <Skeleton className="h-full w-full" />
                        </div>
                    }
                >
                    <HoursPerDayBars />
                </DashboardWidget>
            </CardContent>
        </Card>
    );
}
