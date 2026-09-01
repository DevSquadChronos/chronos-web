import { usePage } from '@inertiajs/react';
import { Clock } from 'lucide-react';
import { Pie, PieChart } from 'recharts';
import DashboardWidget from '@/components/dashboard-widget';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import type { ChartConfig } from '@/components/ui/chart';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import type {
    TimeByProjectPayload,
    TimeByProjectSlice,
} from '@/types/dashboard';

type PageProps = {
    timeByProject: TimeByProjectPayload;
};

type TimeByProjectChartProps = {
    readonly title: string;
};

const SLICE_COLORS = [
    'var(--chart-1)',
    'var(--chart-2)',
    'var(--chart-3)',
    'var(--chart-4)',
    'var(--chart-5)',
];

const OTHER_COLOR = 'var(--chart-6)';

function colorFor(slice: TimeByProjectSlice, index: number): string {
    return slice.key === 'other'
        ? OTHER_COLOR
        : SLICE_COLORS[index % SLICE_COLORS.length];
}

function formatHours(hours: number): string {
    return `${hours.toFixed(1)}h`;
}

function tooltipLabel(slice: TimeByProjectSlice): string {
    return `${slice.label} · ${formatHours(slice.hours)} · ${slice.percentage}%`;
}

function TimeByProjectEmptyState() {
    return (
        <div className="flex flex-1 flex-col items-center justify-center gap-3 py-12 text-center">
            <div className="flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                <Clock className="size-6" />
            </div>

            <div>
                <p className="font-semibold">No hours tracked yet</p>
                <p className="text-sm text-muted-foreground">
                    Time shows up here as soon as someone runs the tracker.
                </p>
            </div>

            <Button variant="outline" size="sm">
                Open tracker
            </Button>
        </div>
    );
}

function TimeByProjectDonut() {
    const { timeByProject } = usePage<PageProps>().props;

    if (timeByProject.length === 0) {
        return <TimeByProjectEmptyState />;
    }

    const chartConfig: ChartConfig = Object.fromEntries(
        timeByProject.map((slice, index) => [
            slice.key,
            { label: slice.label, color: colorFor(slice, index) },
        ]),
    );

    const data = timeByProject.map((slice, index) => ({
        ...slice,
        fill: `var(--color-${slice.key})`,
        color: colorFor(slice, index),
    }));

    return (
        <div className="flex flex-1 flex-col items-center gap-6 sm:flex-row">
            <ChartContainer
                config={chartConfig}
                className="mx-auto size-54 shrink-0"
            >
                <PieChart>
                    <ChartTooltip
                        content={
                            <ChartTooltipContent
                                hideLabel
                                formatter={(value, _name, item) => (
                                    <>
                                        <span
                                            className="size-2.5 shrink-0 rounded-full"
                                            style={{
                                                backgroundColor: (
                                                    item.payload as (typeof data)[number]
                                                ).color,
                                            }}
                                        />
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
                                    </>
                                )}
                            />
                        }
                    />
                    <Pie
                        data={data}
                        dataKey="hours"
                        nameKey="key"
                        innerRadius={45}
                    />
                </PieChart>
            </ChartContainer>

            <ul className="flex w-full flex-1 flex-col gap-2">
                {timeByProject.map((slice, index) => (
                    <li key={slice.key}>
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <button
                                    type="button"
                                    className="flex w-full items-center gap-2 rounded-sm py-1 text-left text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >
                                    <span
                                        className="size-2.5 shrink-0 rounded-full"
                                        style={{
                                            backgroundColor: colorFor(
                                                slice,
                                                index,
                                            ),
                                        }}
                                        aria-hidden="true"
                                    />
                                    <span className="flex-1 truncate">
                                        {slice.label}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {slice.percentage}%
                                    </span>
                                </button>
                            </TooltipTrigger>
                            <TooltipContent>
                                {tooltipLabel(slice)}
                            </TooltipContent>
                        </Tooltip>
                    </li>
                ))}
            </ul>
        </div>
    );
}

export default function TimeByProjectChart({ title }: TimeByProjectChartProps) {
    return (
        <Card className="flex-1">
            <CardHeader className="flex items-center justify-between gap-4">
                <CardTitle>{title}</CardTitle>
            </CardHeader>

            <CardContent className="flex flex-1 flex-col">
                <DashboardWidget
                    slot="timeByProject"
                    fallback={
                        <div className="flex flex-1 flex-col items-center gap-3 py-12">
                            <Skeleton className="size-40 rounded-full" />
                        </div>
                    }
                >
                    <TimeByProjectDonut />
                </DashboardWidget>
            </CardContent>
        </Card>
    );
}
