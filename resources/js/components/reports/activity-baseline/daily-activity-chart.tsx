import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import type { BaselineRow } from '@/types/reports';

const WEEKDAY_LABEL_MAX_DAYS = 10;

type Props = {
    readonly row: BaselineRow;
    readonly periodLabel: string;
};

export function formatDay(date: string): string {
    return new Date(`${date}T00:00:00Z`).toLocaleDateString('en-US', {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
        timeZone: 'UTC',
    });
}

function columnLabel(date: string, dayCount: number): string {
    const day = new Date(`${date}T00:00:00Z`);

    return dayCount > WEEKDAY_LABEL_MAX_DAYS
        ? String(day.getUTCDate())
        : day.toLocaleDateString('en-US', {
              weekday: 'short',
              timeZone: 'UTC',
          });
}

function LegendItem({
    label,
    className,
}: {
    readonly label: string;
    readonly className: string;
}) {
    return (
        <span className="flex items-center gap-1.5">
            <span
                className={cn('size-2.5 rounded-sm', className)}
                aria-hidden="true"
            />
            {label}
        </span>
    );
}

export default function DailyActivityChart({ row, periodLabel }: Props) {
    const { low, high } = row;
    const hasBaseline = low !== null && high !== null;
    const meta = hasBaseline
        ? `Normal range ${low}–${high}% · ${periodLabel}`
        : periodLabel;

    return (
        <Card className="min-w-0 gap-0 p-5">
            <CardHeader className="flex flex-col gap-0.5 px-0">
                <CardTitle className="truncate">
                    Daily activity · {row.name}
                </CardTitle>
                <p className="text-sm text-muted-foreground">{meta}</p>
            </CardHeader>

            <CardContent className="flex min-w-0 flex-col gap-3 px-0 pt-5">
                {row.days.length === 0 ? (
                    <p className="flex h-48 items-center justify-center text-sm font-medium text-muted-foreground">
                        No activity this period.
                    </p>
                ) : (
                    <div>
                        <div
                            className="relative flex h-48 items-end gap-2 border-b border-divider"
                            role="img"
                            aria-label={`Daily activity of ${row.name}`}
                        >
                            {hasBaseline && (
                                <div
                                    className="pointer-events-none absolute inset-x-0 rounded-sm bg-accent dark:bg-white/10"
                                    style={{
                                        bottom: `${Math.max(low, 0)}%`,
                                        height: `${Math.min(high, 100) - Math.max(low, 0)}%`,
                                    }}
                                    aria-hidden="true"
                                />
                            )}
                            {row.days.map((day) => (
                                <Tooltip key={day.date}>
                                    <TooltipTrigger asChild>
                                        <div
                                            className={cn(
                                                'relative min-h-[3px] flex-1 rounded-t-md',
                                                day.flagged
                                                    ? 'bg-danger-500'
                                                    : 'bg-tekhelet dark:bg-thistle',
                                            )}
                                            style={{
                                                height: `${Math.min(day.activity, 100)}%`,
                                            }}
                                        />
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        {day.activity}% · {formatDay(day.date)}
                                        {hasBaseline &&
                                            ` · normal ${low}–${high}%`}
                                    </TooltipContent>
                                </Tooltip>
                            ))}
                        </div>
                        <div className="mt-1.5 flex gap-2">
                            {row.days.map((day) => (
                                <span
                                    key={day.date}
                                    className="flex-1 text-center text-[10px] font-medium whitespace-nowrap text-muted-foreground"
                                >
                                    {columnLabel(day.date, row.days.length)}
                                </span>
                            ))}
                        </div>
                    </div>
                )}

                <div className="flex flex-wrap gap-4 text-xs font-medium text-muted-foreground">
                    <LegendItem
                        label="Within normal range"
                        className="bg-tekhelet dark:bg-thistle"
                    />
                    <LegendItem
                        label="Outside range"
                        className="bg-danger-500"
                    />
                </div>
            </CardContent>
        </Card>
    );
}
