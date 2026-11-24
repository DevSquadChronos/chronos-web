import { CalendarIcon } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { usePortalContainer } from '@/hooks/use-portal-container';
import {
    daysOf,
    monthLabel,
    monthOf,
    shiftMonth,
    weekdayLabels,
} from '@/lib/calendar';
import { useFormat } from '@/lib/format';
import { formatDayLabel, todayIn } from '@/lib/time-entries';
import { cn } from '@/lib/utils';

type Props = {
    readonly date: string;
    readonly timezone: string;
    readonly onSelect: (date: string) => void;
};

export default function DatePicker({ date, timezone, onSelect }: Props) {
    const [open, setOpen] = useState(false);
    const [month, setMonth] = useState(monthOf(date));
    const portalContainer = usePortalContainer();
    const { locale } = useFormat();
    const { t } = useTranslation();

    const today = todayIn(timezone);

    const toggle = (next: boolean) => {
        setOpen(next);

        if (next) {
            setMonth(monthOf(date));
        }
    };

    const select = (value: string) => {
        setOpen(false);

        if (value !== date) {
            onSelect(value);
        }
    };

    return (
        <Popover open={open} onOpenChange={toggle}>
            <PopoverTrigger asChild>
                <button
                    type="button"
                    aria-label={t('time.datePicker.changeDay')}
                    className="flex h-10 items-center gap-2 rounded-full border border-input bg-card px-4 text-sm font-semibold text-foreground transition-colors hover:border-body focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    <CalendarIcon className="size-4 shrink-0 text-muted-foreground" />
                    <span className="min-w-32 text-center">
                        {formatDayLabel(date, timezone, locale)}
                    </span>
                </button>
            </PopoverTrigger>

            <PopoverContent
                container={portalContainer}
                align="center"
                className="w-72 p-3"
            >
                <div className="flex items-center justify-between pb-2">
                    <button
                        type="button"
                        aria-label={t('time.datePicker.previousMonth')}
                        onClick={() => setMonth(shiftMonth(month, -1))}
                        className="rounded-md px-2 py-1 text-muted-foreground transition-colors hover:bg-accent"
                    >
                        &lsaquo;
                    </button>

                    <span className="text-sm font-semibold text-foreground">
                        {monthLabel(month, locale)}
                    </span>

                    <button
                        type="button"
                        aria-label={t('time.datePicker.nextMonth')}
                        onClick={() => setMonth(shiftMonth(month, 1))}
                        disabled={month >= monthOf(today)}
                        className="rounded-md px-2 py-1 text-muted-foreground transition-colors hover:bg-accent disabled:cursor-not-allowed disabled:opacity-40"
                    >
                        &rsaquo;
                    </button>
                </div>

                <div className="grid grid-cols-7 gap-1 text-center text-xs text-muted-foreground">
                    {weekdayLabels(locale).map(({ day, label }) => (
                        <span key={day}>{label}</span>
                    ))}
                </div>

                <div className="grid grid-cols-7 gap-1 pt-1">
                    {daysOf(month).map((day, cell) =>
                        day === null ? (
                            <span key={`empty-${cell}`} />
                        ) : (
                            <button
                                key={day}
                                type="button"
                                onClick={() => select(day)}
                                disabled={day > today}
                                className={cn(
                                    'rounded-md py-1.5 text-sm transition-colors disabled:cursor-not-allowed disabled:opacity-30',
                                    day === date
                                        ? 'bg-segment font-semibold text-white'
                                        : 'text-foreground hover:bg-accent',
                                    day === today && day !== date
                                        ? 'font-semibold ring-1 ring-ring ring-inset'
                                        : '',
                                )}
                            >
                                {Number(day.slice(8))}
                            </button>
                        ),
                    )}
                </div>

                <button
                    type="button"
                    onClick={() => select(today)}
                    className="mt-2 w-full rounded-md py-1.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                >
                    {t('common.today')}
                </button>
            </PopoverContent>
        </Popover>
    );
}
