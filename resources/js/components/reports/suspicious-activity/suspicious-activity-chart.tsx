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

                <ul className="mt-6 grid grid-cols-1 gap-4 @min-[1024px]:grid-cols-2">
                    {report.patterns.map((total) => (
                        <li key={total.pattern} className="flex gap-3">
                            <span
                                aria-hidden="true"
                                className="mt-1 size-3 shrink-0 rounded-sm"
                                style={{
                                    backgroundColor:
                                        PATTERN_CHART_CONFIG[total.pattern]
                                            .color,
                                }}
                            />
                            <div className="flex min-w-0 flex-col gap-0.5">
                                <p className="flex items-baseline justify-between gap-3 text-sm font-bold text-foreground">
                                    <span>{total.label}</span>
                                    <span className="tabular-nums">
                                        {total.count}
                                    </span>
                                </p>
                                <p className="text-[13px]/[18px] font-medium text-muted-foreground">
                                    {total.description}
                                </p>
                            </div>
                        </li>
                    ))}
                </ul>
            </div>
        </section>
    );
}
