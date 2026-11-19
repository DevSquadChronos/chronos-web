import { Bar, BarChart, CartesianGrid, XAxis, YAxis } from 'recharts';
import ManualTimeHeading from '@/components/reports/manual-time/manual-time-heading';
import {
    PATTERN_CHART_CONFIG,
    SUSPICIOUS_ACTIVITY_FRAME_CLASSES,
} from '@/components/reports/suspicious-activity/patterns';
import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import type { SuspiciousActivityReport } from '@/types/reports';

type Props = {
    readonly report: Readonly<SuspiciousActivityReport>;
};

function dayLabel(date: string): string {
    return new Date(`${date}T00:00:00`).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
    });
}

export default function SuspiciousActivityChart({ report }: Props) {
    const data = report.days.map((day) => ({
        date: day.date,
        label: dayLabel(day.date),
        ...day.counts,
    }));

    return (
        <section className="flex flex-col gap-3">
            <ManualTimeHeading
                title="Suspicious activity by day"
                description="Each bar stacks the events of every pattern detected that day."
            />

            <div className={`${SUSPICIOUS_ACTIVITY_FRAME_CLASSES} p-6`}>
                <ChartContainer
                    config={PATTERN_CHART_CONFIG}
                    className="aspect-auto h-60 w-full"
                >
                    <BarChart data={data}>
                        <CartesianGrid vertical={false} />
                        <XAxis
                            dataKey="label"
                            tickLine={false}
                            axisLine={false}
                            minTickGap={16}
                        />
                        <YAxis
                            tickLine={false}
                            axisLine={false}
                            width={32}
                            allowDecimals={false}
                        />
                        <ChartTooltip
                            cursor={false}
                            content={<ChartTooltipContent />}
                        />
                        {report.patterns.map((total, position) => (
                            <Bar
                                key={total.pattern}
                                dataKey={total.pattern}
                                stackId="events"
                                fill={`var(--color-${total.pattern})`}
                                radius={
                                    position === report.patterns.length - 1
                                        ? [4, 4, 0, 0]
                                        : 0
                                }
                            />
                        ))}
                    </BarChart>
                </ChartContainer>

                <div className="mt-4 flex flex-wrap gap-x-4 gap-y-2 text-xs font-medium text-muted-foreground">
                    {report.patterns.map((total) => (
                        <Tooltip key={total.pattern}>
                            <TooltipTrigger asChild>
                                <button
                                    type="button"
                                    className="flex cursor-help items-center gap-1.5 rounded-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >
                                    <span
                                        aria-hidden="true"
                                        className="size-2.5 rounded-sm"
                                        style={{
                                            backgroundColor:
                                                PATTERN_CHART_CONFIG[
                                                    total.pattern
                                                ].color,
                                        }}
                                    />
                                    {total.label}
                                    <span className="text-foreground tabular-nums">
                                        {total.count}
                                    </span>
                                </button>
                            </TooltipTrigger>
                            <TooltipContent className="max-w-64">
                                {total.description}
                            </TooltipContent>
                        </Tooltip>
                    ))}
                </div>
            </div>
        </section>
    );
}
