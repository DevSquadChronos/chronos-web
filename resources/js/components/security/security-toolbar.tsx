import type { TFunction } from 'i18next';
import { CalendarIcon, ChevronDownIcon, Search } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import DateRangePicker from '@/components/screencasts/date-range-picker';
import { Combobox } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { formatDateRange, startOfMonth } from '@/lib/calendar';
import {
    SEGMENTED_LIST_CLASSES,
    SEGMENTED_TRIGGER_CLASSES,
} from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { shiftDate, todayIn } from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import type { ScreencastsShortcut } from '@/types/screencasts';
import type {
    SecurityFilters,
    SecurityPeriod,
    SecurityStatus,
    SecurityType,
    SecurityTypeCounts,
} from '@/types/security';

const MAX_RANGE_DAYS_AFTER_START = 44;

const ALL = 'all';

const TYPES: SecurityType[] = ['command', 'device', 'pattern'];

const STATUSES: SecurityStatus[] = ['open', 'reviewed', 'dismissed'];

const TYPE_TAB_KEYS: Record<SecurityType, string> = {
    command: 'Commands ({{total}})',
    device: 'Devices ({{total}})',
    pattern: 'Patterns ({{total}})',
};

const STATUS_KEYS: Record<SecurityStatus, string> = {
    open: 'Open',
    reviewed: 'Reviewed',
    dismissed: 'Dismissed',
};

const FILTER_CLASSES = 'h-10.5 w-full shrink-0 sm:w-42';

type PresetShortcut = ScreencastsShortcut & {
    period: Exclude<SecurityPeriod, 'range'>;
};

function presetShortcuts(
    today: string,
    t: TFunction,
): readonly PresetShortcut[] {
    return [
        {
            label: t('Last 7 days'),
            period: 'last-7-days',
            view: 'range',
            start: shiftDate(today, -6),
            end: today,
        },
        {
            label: t('Last 2 weeks'),
            period: 'last-2-weeks',
            view: 'range',
            start: shiftDate(today, -13),
            end: today,
        },
        {
            label: t('This month'),
            period: 'this-month',
            view: 'range',
            start: startOfMonth(today),
            end: today,
        },
    ];
}

type Props = {
    readonly filters: SecurityFilters;
    readonly timezone: string;
    readonly typeCounts: SecurityTypeCounts;
    readonly people: { value: string; label: string }[];
    readonly type: SecurityType | null;
    readonly person: string | null;
    readonly status: SecurityStatus | null;
    readonly search: string;
    readonly onPeriodChange: (period: SecurityPeriod) => void;
    readonly onRangeChange: (start: string, end: string) => void;
    readonly onTypeChange: (type: SecurityType | null) => void;
    readonly onPersonChange: (person: string | null) => void;
    readonly onStatusChange: (status: SecurityStatus | null) => void;
    readonly onSearchChange: (search: string) => void;
};

export default function SecurityToolbar({
    filters,
    timezone,
    typeCounts,
    people,
    type,
    person,
    status,
    search,
    onPeriodChange,
    onRangeChange,
    onTypeChange,
    onPersonChange,
    onStatusChange,
    onSearchChange,
}: Props) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const shortcuts = presetShortcuts(todayIn(timezone), t);
    const rangeLabel = formatDateRange(
        filters.start,
        filters.end,
        true,
        locale,
    );

    return (
        <div
            role="toolbar"
            aria-label={t('Security event filters')}
            className="flex flex-col gap-3"
        >
            <div className="flex flex-wrap items-center gap-3">
                <DateRangePicker
                    view="range"
                    rangeStart={filters.start}
                    rangeEnd={filters.end}
                    timezone={timezone}
                    align="start"
                    maxRangeDays={MAX_RANGE_DAYS_AFTER_START}
                    shortcuts={shortcuts}
                    shortcutsPlacement="top"
                    onSelect={onRangeChange}
                    onShortcut={(shortcut) => {
                        const preset = shortcuts.find(
                            (candidate) => candidate.label === shortcut.label,
                        );

                        if (preset !== undefined) {
                            onPeriodChange(preset.period);
                        }
                    }}
                    trigger={
                        <button
                            type="button"
                            aria-label={t('Period, {{range}}', {
                                range: rangeLabel,
                            })}
                            className="select select-sm h-10 w-auto gap-2 rounded-xl px-3.5 text-[13px] font-semibold text-foreground"
                        >
                            <CalendarIcon
                                className="size-4"
                                aria-hidden="true"
                            />
                            <span>{rangeLabel}</span>
                            <ChevronDownIcon
                                className="size-4"
                                aria-hidden="true"
                            />
                        </button>
                    }
                />

                <Tabs
                    value={type ?? ALL}
                    onValueChange={(value) =>
                        onTypeChange(
                            value === ALL ? null : (value as SecurityType),
                        )
                    }
                    className="w-full max-w-full sm:w-auto"
                >
                    <TabsList
                        aria-label={t('Event type')}
                        className={cn(
                            SEGMENTED_LIST_CLASSES,
                            'w-full overflow-x-auto sm:w-fit',
                        )}
                    >
                        <TabsTrigger
                            value={ALL}
                            className={cn(
                                SEGMENTED_TRIGGER_CLASSES,
                                'flex-1 shrink-0 sm:flex-none',
                            )}
                        >
                            {t('All ({{total}})', { total: typeCounts.all })}
                        </TabsTrigger>
                        {TYPES.map((option) => (
                            <TabsTrigger
                                key={option}
                                value={option}
                                className={cn(
                                    SEGMENTED_TRIGGER_CLASSES,
                                    'flex-1 shrink-0 sm:flex-none',
                                )}
                            >
                                {t(TYPE_TAB_KEYS[option], {
                                    total: typeCounts[option],
                                })}
                            </TabsTrigger>
                        ))}
                    </TabsList>
                </Tabs>
            </div>

            <div className="flex w-full flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
                <Combobox
                    label={t('Person')}
                    allLabel={t('Anyone')}
                    placeholder={t('Person')}
                    value={person}
                    groups={[{ heading: t('People'), options: people }]}
                    onChange={onPersonChange}
                    size="sm"
                    className={cn(
                        FILTER_CLASSES,
                        person === null && 'text-muted-foreground',
                    )}
                />

                <Select
                    value={status ?? ALL}
                    onValueChange={(value) =>
                        onStatusChange(
                            value === ALL ? null : (value as SecurityStatus),
                        )
                    }
                >
                    <SelectTrigger
                        size="sm"
                        aria-label={t('Status')}
                        className={cn(
                            FILTER_CLASSES,
                            status === null && 'text-muted-foreground',
                        )}
                    >
                        <SelectValue placeholder={t('Status')} />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={ALL}>{t('Any status')}</SelectItem>
                        {STATUSES.map((option) => (
                            <SelectItem key={option} value={option}>
                                {t(STATUS_KEYS[option])}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>

                <Input
                    size="sm"
                    icon={<Search />}
                    placeholder={t('Search events or people')}
                    aria-label={t('Search events or people')}
                    value={search}
                    onChange={(event) => onSearchChange(event.target.value)}
                    className="w-full max-w-full shrink-0 sm:ms-auto sm:w-65 [&>input]:h-10.5"
                />
            </div>
        </div>
    );
}
