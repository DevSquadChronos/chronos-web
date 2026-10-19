import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { RefObject } from 'react';
import DashboardWidget from '@/components/dashboard-widget';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { formatRangeLabel, resolveDateRange } from '@/lib/resolve-date-range';
import { cn } from '@/lib/utils';
import type {
    DashboardRange,
    HoursPerDayPayload,
    HoursPerDayPoint,
} from '@/types/admin-dashboard';

type PageProps = {
    range: DashboardRange;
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

const WEEKDAY_ABBREVIATIONS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

const FALLBACK_BAR_AREA_HEIGHT = 128;
const MIN_BAR_HEIGHT = 4;
const ZERO_BAR_HEIGHT = 3;
const COLUMN_GAP = 8;
const MIN_LABEL_COLUMN_WIDTH = 32;
const MIN_LABEL_SPACING = 24;

function parseIsoDate(date: string): Date {
    const [year, month, day] = date.split('-').map(Number);

    return new Date(year, month - 1, day);
}

function formatFullLabel(date: Date): string {
    return `${MONTH_ABBREVIATIONS[date.getMonth()]} ${date.getDate()}, ${date.getFullYear()}`;
}

function formatHours(hours: number): string {
    return `${hours.toFixed(1)}h`;
}

function pad(value: number): string {
    return String(value).padStart(2, '0');
}

function columnLabel(point: HoursPerDayPoint, pointCount: number): string {
    if (pointCount <= 7) {
        return WEEKDAY_ABBREVIATIONS[parseIsoDate(point.date).getDay()];
    }

    const date = parseIsoDate(point.date);

    return `${pad(date.getMonth() + 1)}/${pad(date.getDate())}`;
}

function barHeight(
    hours: number,
    maxHours: number,
    areaHeight: number,
): number {
    if (hours <= 0) {
        return ZERO_BAR_HEIGHT;
    }

    return Math.max(
        MIN_BAR_HEIGHT,
        Math.round((hours / maxHours) * areaHeight),
    );
}

function useBarAreaSize(): [
    RefObject<HTMLDivElement | null>,
    { width: number; height: number },
] {
    const ref = useRef<HTMLDivElement>(null);
    const [size, setSize] = useState({
        width: 0,
        height: FALLBACK_BAR_AREA_HEIGHT,
    });

    useEffect(() => {
        const node = ref.current;

        if (!node || typeof ResizeObserver === 'undefined') {
            return;
        }

        const observer = new ResizeObserver(([entry]) => {
            if (entry) {
                setSize({
                    width: entry.contentRect.width,
                    height: entry.contentRect.height,
                });
            }
        });

        observer.observe(node);

        return () => observer.disconnect();
    }, []);

    return [ref, size];
}

function HoursPerDayBars() {
    const { hoursPerDay } = usePage<PageProps>().props;
    const [barAreaRef, { width: barAreaWidth, height: barAreaHeight }] =
        useBarAreaSize();
    const maxHours = Math.max(...hoursPerDay.map((point) => point.hours), 0);

    const columnWidth =
        hoursPerDay.length > 0
            ? (barAreaWidth - COLUMN_GAP * (hoursPerDay.length - 1)) /
              hoursPerDay.length
            : Infinity;
    const rotateLabels =
        barAreaWidth > 0 && columnWidth < MIN_LABEL_COLUMN_WIDTH;
    const labelStep =
        columnWidth > 0 && Number.isFinite(columnWidth)
            ? Math.max(1, Math.ceil(MIN_LABEL_SPACING / columnWidth))
            : 1;

    return (
        <div className="flex h-full min-h-32 w-full min-w-0 flex-1 flex-col">
            <div
                ref={barAreaRef}
                className="flex min-h-0 min-w-0 flex-1 items-end gap-2"
            >
                {hoursPerDay.map((point) => (
                    <Tooltip key={point.date}>
                        <TooltipTrigger asChild>
                            <div
                                style={{
                                    height: barHeight(
                                        point.hours,
                                        maxHours,
                                        barAreaHeight,
                                    ),
                                }}
                                className={cn(
                                    'min-h-[3px] w-full flex-1 rounded-t-md',
                                    point.hours > 0
                                        ? 'bg-indigo-700'
                                        : 'bg-slate-200 dark:bg-slate-600',
                                )}
                            />
                        </TooltipTrigger>
                        <TooltipContent>
                            {formatHours(point.hours)} —{' '}
                            {formatFullLabel(parseIsoDate(point.date))}
                        </TooltipContent>
                    </Tooltip>
                ))}
            </div>

            <div
                className={cn(
                    'flex min-w-0 gap-2',
                    rotateLabels ? 'mt-3' : 'mt-1.5',
                )}
            >
                {hoursPerDay.map((point, index) => {
                    const showLabel =
                        index % labelStep === 0 ||
                        index === hoursPerDay.length - 1;

                    return (
                        <div
                            key={point.date}
                            className="flex min-w-0 flex-1 justify-center"
                        >
                            {showLabel && (
                                <span
                                    className={cn(
                                        'text-[10px] font-medium tracking-[0.25px] whitespace-nowrap text-slate-400',
                                        rotateLabels && '-rotate-45',
                                    )}
                                >
                                    {columnLabel(point, hoursPerDay.length)}
                                </span>
                            )}
                        </div>
                    );
                })}
            </div>
        </div>
    );
}

export default function HoursPerDayChart({ title }: HoursPerDayChartProps) {
    const { range } = usePage<PageProps>().props;
    const { startDate, endDate } = resolveDateRange(range);

    return (
        <Card className="min-w-0 flex-1 gap-0 p-5">
            <CardHeader className="flex items-center justify-between px-0">
                <CardTitle>{title}</CardTitle>
                <p className="text-sm text-slate-400">
                    {formatRangeLabel(startDate, endDate)}
                </p>
            </CardHeader>

            <CardContent className="flex min-w-0 flex-1 flex-col px-0 pt-5">
                <DashboardWidget
                    slot="hoursPerDay"
                    fallback={
                        <div className="flex h-full min-h-32 w-full flex-1 items-end gap-2">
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
