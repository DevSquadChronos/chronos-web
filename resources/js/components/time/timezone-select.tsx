import { router } from '@inertiajs/react';
import { CheckIcon, ChevronsUpDownIcon, GlobeIcon } from 'lucide-react';
import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { usePortalContainer } from '@/hooks/use-portal-container';
import {
    describeTimezone,
    listTimezones,
    resolveBrowserTimezone,
} from '@/lib/timezones';
import { cn } from '@/lib/utils';
import timezoneRoute from '@/routes/time/timezone';

type Props = {
    readonly organization: string;
    readonly timezone: string;
    readonly readOnly?: boolean;
    readonly className?: string;
};

const matchesSearch = (value: string, search: string): number =>
    value.toLowerCase().includes(search.trim().toLowerCase()) ? 1 : 0;

export default function TimezoneSelect({
    organization,
    timezone,
    readOnly = false,
    className,
}: Props) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const portalContainer = usePortalContainer();

    const browserTimezone = resolveBrowserTimezone();
    const options = useMemo(() => listTimezones(), []);

    const select = (value: string) => {
        setOpen(false);

        if (value === timezone) {
            return;
        }

        router.put(
            timezoneRoute.update.url({ organization }),
            { timezone: value },
            { preserveScroll: true },
        );
    };

    if (readOnly) {
        return (
            <span
                aria-label={t('Time zone of the member being viewed')}
                className="select select-sm max-w-64 cursor-not-allowed border-slate-200 bg-slate-50 text-slate-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-400"
            >
                <GlobeIcon className="size-4 shrink-0 text-slate-400" />
                <span className="truncate">{describeTimezone(timezone)}</span>
            </span>
        );
    }

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <button
                    type="button"
                    data-slot="select-trigger"
                    data-size="sm"
                    role="combobox"
                    aria-expanded={open}
                    aria-label={t('Time zone')}
                    className={cn(
                        'select select-sm max-w-64 justify-between font-normal',
                        className,
                    )}
                >
                    <span className="flex min-w-0 items-center gap-2">
                        <GlobeIcon className="size-4 shrink-0 text-slate-400" />
                        <span className="truncate">
                            {describeTimezone(timezone)}
                        </span>
                    </span>
                    <ChevronsUpDownIcon className="ml-2 size-4 shrink-0 opacity-50" />
                </button>
            </PopoverTrigger>

            <PopoverContent
                container={portalContainer}
                align="start"
                className="w-80 p-0"
            >
                <Command filter={matchesSearch}>
                    <CommandInput
                        placeholder={t('Search by city or time zone')}
                    />
                    <CommandList>
                        <CommandEmpty>{t('No time zone found.')}</CommandEmpty>
                        <CommandGroup>
                            {options.map((option) => (
                                <CommandItem
                                    key={option.value}
                                    className="flex items-center justify-between gap-2"
                                    value={`${option.label} ${option.value}`}
                                    onSelect={() => select(option.value)}
                                >
                                    <span className="min-w-0 flex-1 truncate">
                                        {option.label}
                                        {option.value === browserTimezone && (
                                            <span className="text-slate-400 dark:text-slate-500">
                                                {' '}
                                                {t('(yours)')}
                                            </span>
                                        )}
                                    </span>
                                    <CheckIcon
                                        className={cn(
                                            'ml-2 size-4 shrink-0',
                                            option.value === timezone
                                                ? 'opacity-100'
                                                : 'opacity-0',
                                        )}
                                    />
                                </CommandItem>
                            ))}
                        </CommandGroup>
                    </CommandList>
                </Command>
            </PopoverContent>
        </Popover>
    );
}
