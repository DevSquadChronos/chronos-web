import { CalendarIcon, ChevronDownIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import DateRangePicker from '@/components/screencasts/date-range-picker';
import { formatDateRange, startOfMonth, startOfWeek } from '@/lib/calendar';
import { useFormat } from '@/lib/format';
import { shiftDate, todayIn } from '@/lib/time-entries';
import type { DashboardWindow } from '@/types/dashboard';
import type { ReportPreset } from '@/types/reports';
import type { ScreencastsShortcut } from '@/types/screencasts';

const MAX_RANGE_DAYS_AFTER_START = 44;

type PresetShortcut = Omit<ScreencastsShortcut, 'label'> & {
    period: ReportPreset;
    labelKey: string;
};

function presetShortcuts(today: string): readonly PresetShortcut[] {
    const thisWeek = startOfWeek(today);

    return [
        {
            labelKey: 'common.period.yesterday',
            period: 'yesterday',
            view: 'range',
            start: shiftDate(today, -1),
            end: shiftDate(today, -1),
        },
        {
            labelKey: 'common.period.thisWeek',
            period: 'this-week',
            view: 'range',
            start: thisWeek,
            end: today,
        },
        {
            labelKey: 'reports.dateRange.presets.lastWeek',
            period: 'last-week',
            view: 'range',
            start: shiftDate(thisWeek, -7),
            end: shiftDate(thisWeek, -1),
        },
        {
            labelKey: 'common.period.thisMonth',
            period: 'this-month',
            view: 'range',
            start: startOfMonth(today),
            end: today,
        },
    ];
}

type Props = {
    readonly window: Readonly<DashboardWindow>;
    readonly timezone: string;
    readonly onPreset: (preset: ReportPreset) => void;
    readonly onRange: (start: string, end: string) => void;
};

export default function ReportDateRange({
    window,
    timezone,
    onPreset,
    onRange,
}: Props) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const shortcuts = presetShortcuts(todayIn(timezone)).map((shortcut) => ({
        ...shortcut,
        label: t(shortcut.labelKey),
    }));
    const label = formatDateRange(
        window.startDate,
        window.endDate,
        true,
        locale,
    );

    return (
        <DateRangePicker
            view="range"
            rangeStart={window.startDate}
            rangeEnd={window.endDate}
            timezone={timezone}
            align="start"
            maxRangeDays={MAX_RANGE_DAYS_AFTER_START}
            shortcuts={shortcuts}
            shortcutsPlacement="top"
            onSelect={onRange}
            onShortcut={(shortcut) => {
                const preset = shortcuts.find(
                    (candidate) => candidate.label === shortcut.label,
                );

                if (preset !== undefined) {
                    onPreset(preset.period);
                }
            }}
            trigger={
                <button
                    type="button"
                    aria-label={t('reports.dateRange.ariaLabel', {
                        range: label,
                    })}
                    className="select select-sm h-10 w-auto gap-2 rounded-xl px-3.5 text-[13px] font-semibold text-foreground"
                >
                    <CalendarIcon className="size-4" aria-hidden="true" />
                    <span>{label}</span>
                    <ChevronDownIcon className="size-4" aria-hidden="true" />
                </button>
            }
        />
    );
}
