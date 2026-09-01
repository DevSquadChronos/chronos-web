import { usePage } from '@inertiajs/react';
import DashboardWidget from '@/components/dashboard-widget';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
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

function niceNumber(range: number, round: boolean): number {
    if (range <= 0) {
        return 0;
    }

    const exponent = Math.floor(Math.log10(range));
    const fraction = range / 10 ** exponent;

    let niceFraction: number;

    if (round) {
        if (fraction < 1.5) {
            niceFraction = 1;
        } else if (fraction < 3) {
            niceFraction = 2;
        } else if (fraction < 7) {
            niceFraction = 5;
        } else {
            niceFraction = 10;
        }
    } else if (fraction <= 1) {
        niceFraction = 1;
    } else if (fraction <= 2) {
        niceFraction = 2;
    } else if (fraction <= 5) {
        niceFraction = 5;
    } else {
        niceFraction = 10;
    }

    return niceFraction * 10 ** exponent;
}

export function computeYAxisTicks(
    maxValue: number,
    tickCountTarget = 4,
): number[] {
    if (maxValue <= 0) {
        return [0, 0.5, 1];
    }

    const niceRange = niceNumber(maxValue, false);
    const step = niceNumber(niceRange / (tickCountTarget - 1), true);
    const niceMax = Math.ceil(maxValue / step) * step;

    const ticks: number[] = [];

    for (let tick = 0; tick <= niceMax + step / 2; tick += step) {
        ticks.push(Math.round(tick * 100) / 100);
    }

    return ticks;
}

function labelStep(pointCount: number): number {
    return pointCount <= 14 ? 1 : Math.ceil(pointCount / 8);
}

function HoursPerDayBars() {
    const { hoursPerDay } = usePage<PageProps>().props;

    const maxHours = Math.max(0, ...hoursPerDay.map((point) => point.hours));
    const ticks = computeYAxisTicks(maxHours);
    const axisMax = ticks[ticks.length - 1];
    const step = labelStep(hoursPerDay.length);

    return (
        <div className="flex h-full min-h-40 w-full flex-1 gap-3">
            <div className="flex h-full flex-col justify-between text-right text-xs text-muted-foreground">
                {[...ticks].reverse().map((tick) => (
                    <span key={tick}>{tick}h</span>
                ))}
            </div>

            <div className="flex h-full flex-1 items-end gap-1">
                {hoursPerDay.map((point, index) => {
                    const heightPercent =
                        axisMax > 0
                            ? Math.max(
                                  (point.hours / axisMax) * 100,
                                  point.hours > 0 ? 2 : 1,
                              )
                            : 1;
                    const showLabel =
                        index % step === 0 || index === hoursPerDay.length - 1;

                    return (
                        <div
                            key={point.date}
                            className="flex h-full flex-1 flex-col items-center justify-end gap-1"
                        >
                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <button
                                        type="button"
                                        className="flex h-full w-full items-end rounded-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    >
                                        <span
                                            className="w-full rounded-t-sm bg-primary/80"
                                            style={{
                                                height: `${heightPercent}%`,
                                            }}
                                            aria-hidden="true"
                                        />
                                    </button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    {formatFullLabel(point.date)} ·{' '}
                                    {formatHours(point.hours)}
                                </TooltipContent>
                            </Tooltip>

                            <span
                                className="h-3 text-[10px] text-muted-foreground"
                                aria-hidden={!showLabel}
                            >
                                {showLabel ? formatShortLabel(point.date) : ''}
                            </span>
                        </div>
                    );
                })}
            </div>
        </div>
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
