import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    daysOf,
    monthLabel,
    monthOf,
    shiftMonth,
    weekdayLabels,
} from '@/lib/calendar';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';

export type DateRange = {
    readonly start: string | null;
    readonly end: string | null;
};

type Props = {
    readonly range: DateRange;
    readonly today: string;
    readonly onChange: (range: DateRange) => void;
};

const NAV_BUTTON_CLASSES =
    'disabled:pointer-events-none disabled:opacity-30 rounded-md px-2 py-1 text-muted-foreground transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';

export default function DateRangePicker({ range, today, onChange }: Props) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const [month, setMonth] = useState(monthOf(today));
    const [hovered, setHovered] = useState<string | null>(null);

    const pick = (day: string) => {
        if (range.start === null || range.end !== null) {
            onChange({ start: day, end: null });

            return;
        }

        onChange(
            day < range.start
                ? { start: day, end: range.start }
                : { start: range.start, end: day },
        );
    };

    const previewEnd =
        range.start !== null && range.end === null && hovered !== null
            ? hovered
            : range.end;
    const lower =
        range.start !== null && previewEnd !== null && previewEnd < range.start
            ? previewEnd
            : range.start;
    const upper =
        range.start !== null && previewEnd !== null && previewEnd < range.start
            ? range.start
            : (previewEnd ?? range.start);

    return (
        <div>
            <div className="flex items-center justify-between pb-4">
                <button
                    type="button"
                    aria-label={t('Previous month')}
                    disabled={month <= monthOf(today)}
                    onClick={() => setMonth(shiftMonth(month, -1))}
                    className={NAV_BUTTON_CLASSES}
                >
                    &lsaquo;
                </button>

                <span className="text-sm font-semibold text-foreground">
                    {monthLabel(month, locale)}
                </span>

                <button
                    type="button"
                    aria-label={t('Next month')}
                    onClick={() => setMonth(shiftMonth(month, 1))}
                    className={NAV_BUTTON_CLASSES}
                >
                    &rsaquo;
                </button>
            </div>

            <div className="grid grid-cols-7 pb-1 text-center text-xs text-muted-foreground">
                {weekdayLabels(locale).map(({ day, label }) => (
                    <span key={day}>{label}</span>
                ))}
            </div>

            <div
                className="grid grid-cols-7 gap-y-1.5 pt-2"
                onMouseLeave={() => setHovered(null)}
            >
                {daysOf(month).map((day, cell) => {
                    if (day === null) {
                        return <span key={`empty-${cell}`} />;
                    }

                    const isStart = day === lower;
                    const isEnd = day === upper;
                    const isEndpoint = isStart || isEnd;
                    const isBetween =
                        lower !== null &&
                        upper !== null &&
                        day > lower &&
                        day < upper;
                    const inBand = lower !== upper && (isEndpoint || isBetween);
                    const column = cell % 7;
                    const isPast = day < today;

                    return (
                        <div
                            key={day}
                            className={cn(
                                inBand && 'bg-segment/10',
                                inBand &&
                                    (isStart || column === 0) &&
                                    'rounded-l-md',
                                inBand &&
                                    (isEnd || column === 6) &&
                                    'rounded-r-md',
                            )}
                        >
                            <button
                                type="button"
                                aria-pressed={isEndpoint || isBetween}
                                disabled={isPast}
                                onClick={() => pick(day)}
                                onMouseEnter={() => setHovered(day)}
                                className={cn(
                                    'w-full rounded-md py-2 text-sm transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                    inBand &&
                                        isStart &&
                                        column !== 6 &&
                                        'rounded-r-none',
                                    inBand &&
                                        isEnd &&
                                        column !== 0 &&
                                        'rounded-l-none',
                                    isEndpoint
                                        ? 'bg-segment font-semibold text-white'
                                        : isBetween
                                          ? 'text-foreground'
                                          : isPast
                                            ? 'cursor-not-allowed text-muted-foreground/40'
                                            : 'text-foreground hover:bg-accent',
                                    day === today && !isEndpoint && !isBetween
                                        ? 'font-semibold ring-1 ring-ring ring-inset'
                                        : '',
                                )}
                            >
                                {Number(day.slice(8))}
                            </button>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
