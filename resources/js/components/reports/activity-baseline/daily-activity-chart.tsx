import { ChartColumn, Table2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { TABLE_HEAD_BAND_CLASSES } from '@/lib/dashboard';
import { DEFAULT_LOCALE_TAG, formatDate, useFormat } from '@/lib/format';
import { formatPercentage } from '@/lib/reports';
import { cn } from '@/lib/utils';
import type { BaselineRow, DailyActivity } from '@/types/reports';

const DENSE_AFTER_DAYS = 10;

const MAX_AXIS_LABELS = 12;

const AXIS_TICKS = [100, 75, 50, 25, 0];

type View = 'chart' | 'table';

type Props = {
    readonly row: BaselineRow;
    readonly periodLabel: string;
};

export function formatDay(
    date: string,
    locale: string = DEFAULT_LOCALE_TAG,
): string {
    return formatDate(
        `${date}T00:00:00Z`,
        {
            weekday: 'short',
            month: 'short',
            day: 'numeric',
            timeZone: 'UTC',
        },
        locale,
    );
}

function columnLabel(date: string, dayCount: number, locale: string): string {
    const day = new Date(`${date}T00:00:00Z`);

    return dayCount > DENSE_AFTER_DAYS
        ? String(day.getUTCDate())
        : formatDate(day, { weekday: 'short', timeZone: 'UTC' }, locale);
}

function barColor(day: DailyActivity): string {
    return day.flagged ? 'bg-danger-600' : 'bg-tekhelet dark:bg-thistle';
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

function Bars({
    days,
    normal,
}: {
    readonly days: readonly DailyActivity[];
    readonly normal: string | null;
}) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const [hovered, setHovered] = useState<string | null>(null);
    const isDense = days.length > DENSE_AFTER_DAYS;
    const labelStep = Math.ceil(days.length / MAX_AXIS_LABELS);
    const columnGap = isDense ? 'gap-1' : 'gap-2';

    return (
        <div className="flex gap-2">
            <div
                className="relative h-48 w-9 shrink-0 font-mono text-[11px] text-muted-foreground"
                aria-hidden="true"
            >
                {AXIS_TICKS.map((tick) => (
                    <span
                        key={tick}
                        className="absolute right-0 translate-y-1/2"
                        style={{ bottom: `${tick}%` }}
                    >
                        {formatPercentage(tick, locale)}
                    </span>
                ))}
            </div>

            <div className="min-w-0 flex-1">
                <div
                    className="relative h-48"
                    role="img"
                    aria-label={t('reports.dailyActivity.title')}
                >
                    {AXIS_TICKS.map((tick) => (
                        <span
                            key={tick}
                            className="absolute inset-x-0 border-t border-divider"
                            style={{ bottom: `${tick}%` }}
                            aria-hidden="true"
                        />
                    ))}

                    <div className={cn('absolute inset-0 flex', columnGap)}>
                        {days.map((day) => (
                            <div key={day.date} className="relative flex-1">
                                <Tooltip>
                                    <TooltipTrigger asChild>
                                        <div
                                            className={cn(
                                                'absolute inset-x-[12%] bottom-0 flex flex-col items-center transition-opacity',
                                                hovered !== null &&
                                                    hovered !== day.date &&
                                                    'opacity-40',
                                            )}
                                            style={{
                                                height: isDense
                                                    ? `${Math.min(day.activity, 100)}%`
                                                    : `calc(${Math.min(day.activity, 100)}% + 20px)`,
                                            }}
                                            onMouseEnter={() =>
                                                setHovered(day.date)
                                            }
                                            onMouseLeave={() =>
                                                setHovered(null)
                                            }
                                        >
                                            {isDense ? null : (
                                                <span className="h-5 font-mono text-xs font-bold text-foreground">
                                                    {formatPercentage(
                                                        day.activity,
                                                        locale,
                                                    )}
                                                </span>
                                            )}
                                            <span
                                                className={cn(
                                                    'min-h-[3px] w-full flex-1 rounded-t-md',
                                                    barColor(day),
                                                )}
                                            />
                                        </div>
                                    </TooltipTrigger>
                                    <TooltipContent className="flex flex-col gap-0.5">
                                        <span className="font-mono text-xs opacity-70">
                                            {columnLabel(day.date, 1, locale)}
                                        </span>
                                        <span className="text-sm font-bold">
                                            {formatPercentage(
                                                day.activity,
                                                locale,
                                            )}
                                        </span>
                                        <span className="text-xs opacity-70">
                                            {normal === null
                                                ? formatDay(day.date, locale)
                                                : t(
                                                      'reports.dailyActivity.tooltipNormal',
                                                      {
                                                          date: formatDay(
                                                              day.date,
                                                              locale,
                                                          ),
                                                          range: normal,
                                                      },
                                                  )}
                                        </span>
                                    </TooltipContent>
                                </Tooltip>
                            </div>
                        ))}
                    </div>
                </div>

                <div className={cn('mt-2 flex', columnGap)}>
                    {days.map((day, index) => (
                        <span
                            key={day.date}
                            className={cn(
                                'flex min-w-0 flex-1 justify-center font-mono text-xs whitespace-nowrap text-muted-foreground',
                                hovered === day.date &&
                                    'font-bold text-foreground',
                            )}
                        >
                            {index % labelStep === 0
                                ? columnLabel(day.date, days.length, locale)
                                : null}
                        </span>
                    ))}
                </div>
            </div>
        </div>
    );
}

function DaysTable({ days }: { readonly days: readonly DailyActivity[] }) {
    const { t } = useTranslation();
    const { locale } = useFormat();

    return (
        <div className="max-h-[420px] overflow-auto rounded-xl border border-border">
            <table className="w-full text-sm">
                <thead
                    className={cn('sticky top-0 z-10', TABLE_HEAD_BAND_CLASSES)}
                >
                    <tr className="text-[11px]/4 font-bold tracking-[0.08em] text-white uppercase">
                        <th scope="col" className="px-4 py-3 text-left">
                            {t('reports.columns.day')}
                        </th>
                        <th scope="col" className="px-4 py-3 text-right">
                            {t('reports.columns.activity')}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {days.map((day) => (
                        <tr
                            key={day.date}
                            className="border-b border-divider font-medium text-foreground last:border-b-0"
                        >
                            <td className="px-4 py-2.5">
                                {formatDay(day.date, locale)}
                            </td>
                            <td
                                className={cn(
                                    'px-4 py-2.5 text-right tabular-nums',
                                    day.flagged &&
                                        'font-bold text-danger-600 dark:text-danger-300',
                                )}
                            >
                                {formatPercentage(day.activity, locale)}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export default function DailyActivityChart({ row, periodLabel }: Props) {
    const { t } = useTranslation();
    const { locale, number } = useFormat();
    const [view, setView] = useState<View>('chart');
    const { low, high } = row;
    const normal =
        low === null || high === null
            ? null
            : `${number(low)}–${formatPercentage(high, locale)}`;
    const meta =
        normal === null
            ? periodLabel
            : t('reports.dailyActivity.meta', {
                  range: normal,
                  period: periodLabel,
              });
    const isTable = view === 'table';
    const ToggleIcon = isTable ? ChartColumn : Table2;

    return (
        <Card className="min-w-0 gap-0 p-5">
            <CardHeader className="flex flex-row items-start justify-between gap-3 px-0">
                <div className="flex min-w-0 flex-col gap-0.5">
                    <CardTitle className="truncate">
                        {t('reports.dailyActivity.cardTitle', {
                            name: row.name,
                        })}
                    </CardTitle>
                    <p className="text-sm text-muted-foreground">{meta}</p>
                </div>
                {row.days.length === 0 ? null : (
                    <button
                        type="button"
                        aria-pressed={isTable}
                        aria-label={
                            isTable
                                ? t('reports.actions.showAsChart')
                                : t('reports.actions.showAsTable')
                        }
                        onClick={() => setView(isTable ? 'chart' : 'table')}
                        className="flex size-[30px] shrink-0 items-center justify-center rounded-full text-body transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <ToggleIcon className="size-4" aria-hidden="true" />
                    </button>
                )}
            </CardHeader>

            <CardContent className="flex min-w-0 flex-col gap-4 px-0 pt-5">
                {row.days.length === 0 ? (
                    <p className="flex h-48 items-center justify-center text-sm font-medium text-muted-foreground">
                        {t('reports.dailyActivity.empty')}
                    </p>
                ) : isTable ? (
                    <DaysTable days={row.days} />
                ) : (
                    <>
                        <Bars days={row.days} normal={normal} />
                        <div className="flex flex-wrap gap-4 text-xs font-medium text-muted-foreground">
                            <LegendItem
                                label={t('reports.dailyActivity.legend.within')}
                                className="bg-tekhelet dark:bg-thistle"
                            />
                            <LegendItem
                                label={t(
                                    'reports.dailyActivity.legend.outside',
                                )}
                                className="bg-danger-600"
                            />
                        </div>
                    </>
                )}
            </CardContent>
        </Card>
    );
}
