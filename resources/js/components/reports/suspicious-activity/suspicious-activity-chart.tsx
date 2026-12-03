import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';
import { Bar, BarChart, CartesianGrid, XAxis, YAxis } from 'recharts';
import ManualTimeHeading from '@/components/reports/manual-time/manual-time-heading';
import {
    PATTERN_COLORS,
    PATTERN_DESCRIPTION_KEYS,
    PATTERN_LABEL_KEYS,
    SUSPICIOUS_ACTIVITY_FRAME_CLASSES,
    SUSPICIOUS_ACTIVITY_PATTERNS,
} from '@/components/reports/suspicious-activity/patterns';
import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import type { ChartConfig } from '@/components/ui/chart';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { formatDate, useFormat } from '@/lib/format';
import type { SuspiciousActivityReport } from '@/types/reports';

type Props = {
    readonly report: Readonly<SuspiciousActivityReport>;
};

export default function SuspiciousActivityChart({ report }: Props) {
    const { t } = useTranslation();
    const { locale, number } = useFormat();

    const config = useMemo<ChartConfig>(
        () =>
            Object.fromEntries(
                SUSPICIOUS_ACTIVITY_PATTERNS.map((pattern) => [
                    pattern,
                    {
                        label: t(PATTERN_LABEL_KEYS[pattern]),
                        color: PATTERN_COLORS[pattern],
                    },
                ]),
            ),
        [t],
    );

    const data = report.days.map((day) => ({
        date: day.date,
        label: formatDate(
            `${day.date}T00:00:00Z`,
            { month: 'short', day: 'numeric', timeZone: 'UTC' },
            locale,
        ),
        ...day.counts,
    }));

    return (
        <section className="flex flex-col gap-3">
            <ManualTimeHeading
                title={t('Suspicious activity by day')}
                description={t(
                    'Each bar stacks the events of every pattern detected that day.',
                )}
            />

            <div className={`${SUSPICIOUS_ACTIVITY_FRAME_CLASSES} p-6`}>
                <ChartContainer
                    config={config}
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
                                                PATTERN_COLORS[total.pattern],
                                        }}
                                    />
                                    {t(PATTERN_LABEL_KEYS[total.pattern])}
                                    <span className="text-foreground tabular-nums">
                                        {number(total.count)}
                                    </span>
                                </button>
                            </TooltipTrigger>
                            <TooltipContent className="max-w-64">
                                {t(PATTERN_DESCRIPTION_KEYS[total.pattern])}
                            </TooltipContent>
                        </Tooltip>
                    ))}
                </div>
            </div>
        </section>
    );
}
