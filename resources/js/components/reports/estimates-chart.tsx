import { Bar, BarChart, CartesianGrid, Cell, XAxis, YAxis } from 'recharts';
import {
    GROUP_COLUMN_LABELS,
    formatHours,
} from '@/components/reports/estimates-table';
import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import type { ChartConfig } from '@/components/ui/chart';
import { TABLE_HEAD_BAND_CLASSES } from '@/lib/dashboard';
import { cn } from '@/lib/utils';
import type { EstimateGroup, EstimateRow } from '@/types/reports';

const CHART_CONFIG = {
    tracked: { label: 'Tracked', color: 'var(--series-1)' },
    estimated: { label: 'Estimated', color: 'var(--text-primary)' },
} satisfies ChartConfig;

const OVER_COLOR = 'var(--color-danger-400)';

const BAR_SIZE = 28;

type Datum = {
    key: string;
    short: string;
    label: string;
    tracked: number;
    estimated: number;
};

type TickShapeProps = {
    readonly x?: number;
    readonly y?: number;
    readonly width?: number;
};

function EstimateTick({ x = 0, y = 0, width = 0 }: TickShapeProps) {
    return (
        <rect
            x={x - 4}
            y={y - 1.5}
            width={width + 8}
            height={3}
            rx={1.5}
            fill="var(--color-estimated)"
        />
    );
}

function shortLabel(group: EstimateGroup, row: EstimateRow): string {
    if (row.key === '') {
        return group === 'sprint' ? 'None' : 'No epic';
    }

    if (group === 'sprint') {
        const number = row.label.replace(/\D/g, '');

        return number === '' ? row.label : `S${number}`;
    }

    if (group === 'task') {
        return row.key.split('-')[1] ?? row.key;
    }

    return row.label;
}

export type EstimatesChartView = 'chart' | 'table';

function EstimatesChartTable({
    group,
    data,
    visible,
}: {
    readonly group: EstimateGroup;
    readonly data: Datum[];
    readonly visible: boolean;
}) {
    const numeric = 'px-4 text-right whitespace-nowrap tabular-nums';

    return (
        <div
            className={cn(
                visible
                    ? 'overflow-hidden rounded-lg border border-divider'
                    : 'sr-only',
            )}
        >
            <table className="w-full text-[13px]/[18px] font-medium text-body">
                <caption className="sr-only">
                    Estimated vs. tracked by {group}
                </caption>
                <thead className={TABLE_HEAD_BAND_CLASSES}>
                    <tr className="h-11 text-xs font-bold tracking-[0.08em] text-white uppercase">
                        <th scope="col" className="px-4 text-left">
                            {GROUP_COLUMN_LABELS[group]}
                        </th>
                        <th scope="col" className="px-4 text-right">
                            Estimated
                        </th>
                        <th scope="col" className="px-4 text-right">
                            Tracked
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {data.map((datum) => (
                        <tr
                            key={datum.key}
                            className="h-11 border-t border-divider"
                        >
                            <th
                                scope="row"
                                className="max-w-0 truncate px-4 text-left font-medium"
                            >
                                {datum.label}
                            </th>
                            <td className={numeric}>
                                {formatHours(datum.estimated * 3600)}
                            </td>
                            <td
                                className={cn(
                                    numeric,
                                    'font-semibold text-foreground',
                                )}
                            >
                                {formatHours(datum.tracked * 3600)}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

type Props = {
    readonly group: EstimateGroup;
    readonly rows: EstimateRow[];
    readonly view: EstimatesChartView;
};

export default function EstimatesChart({ group, rows, view }: Props) {
    const data: Datum[] = rows.map((row) => ({
        key: row.key || 'none',
        short: shortLabel(group, row),
        label: row.taskKey ? `${row.taskKey} ${row.label}` : row.label,
        tracked: row.trackedSeconds / 3600,
        estimated: row.estimatedSeconds / 3600,
    }));

    if (view === 'table') {
        return <EstimatesChartTable group={group} data={data} visible />;
    }

    return (
        <>
            <ChartContainer
                config={CHART_CONFIG}
                className="aspect-auto h-60 w-full"
                aria-hidden="true"
            >
                <BarChart data={data} barGap={-BAR_SIZE}>
                    <CartesianGrid vertical={false} />
                    <XAxis
                        dataKey="short"
                        tickLine={false}
                        axisLine={false}
                        interval={0}
                    />
                    <YAxis
                        tickLine={false}
                        axisLine={false}
                        width={48}
                        allowDecimals={false}
                        tickFormatter={(value: number) => `${value}h`}
                    />
                    <ChartTooltip
                        cursor={false}
                        content={
                            <ChartTooltipContent
                                labelFormatter={(_, payload) =>
                                    payload[0]?.payload.label
                                }
                                formatter={(value, name) => (
                                    <span className="flex w-full justify-between gap-4">
                                        <span className="text-muted-foreground">
                                            {CHART_CONFIG[
                                                name as keyof typeof CHART_CONFIG
                                            ]?.label ?? name}
                                        </span>
                                        <span className="font-mono tabular-nums">
                                            {formatHours(Number(value) * 3600)}
                                        </span>
                                    </span>
                                )}
                            />
                        }
                    />
                    <Bar
                        dataKey="tracked"
                        barSize={BAR_SIZE}
                        radius={[4, 4, 0, 0]}
                    >
                        {data.map((datum) => (
                            <Cell
                                key={datum.key}
                                fill={
                                    datum.tracked > datum.estimated
                                        ? OVER_COLOR
                                        : 'var(--color-tracked)'
                                }
                            />
                        ))}
                    </Bar>
                    <Bar
                        dataKey="estimated"
                        barSize={BAR_SIZE}
                        shape={<EstimateTick />}
                        fill="var(--color-estimated)"
                    />
                </BarChart>
            </ChartContainer>

            <EstimatesChartTable group={group} data={data} visible={false} />
        </>
    );
}
