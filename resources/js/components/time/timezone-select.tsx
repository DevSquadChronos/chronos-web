import { router } from '@inertiajs/react';
import { CheckIcon, ChevronDownIcon, GlobeIcon } from 'lucide-react';
import { useMemo, useState } from 'react';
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
                aria-label="Time zone of the member being viewed"
                className="flex h-9 max-w-64 items-center gap-2 rounded-md border border-slate-200 bg-slate-50 px-3 text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-400"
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
                    aria-label="Time zone"
                    className={cn(
                        'flex h-9 max-w-64 items-center gap-2 rounded-md border border-slate-300 bg-white px-3 text-sm text-slate-700 transition-colors hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none dark:border-slate-600 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800 dark:focus-visible:ring-indigo-400',
                        className,
                    )}
                >
                    <GlobeIcon className="size-4 shrink-0 text-slate-400" />
                    <span className="truncate">
                        {describeTimezone(timezone)}
                    </span>
                    <ChevronDownIcon className="size-4 shrink-0 text-slate-400" />
                </button>
            </PopoverTrigger>

            <PopoverContent
                container={portalContainer}
                align="end"
                className="w-80 p-0"
            >
                <Command filter={matchesSearch}>
                    <CommandInput placeholder="Search by city or time zone" />
                    <CommandList>
                        <CommandEmpty>No time zone found.</CommandEmpty>
                        <CommandGroup>
                            {options.map((option) => (
                                <CommandItem
                                    key={option.value}
                                    value={`${option.label} ${option.value}`}
                                    onSelect={() => select(option.value)}
                                >
                                    <CheckIcon
                                        className={cn(
                                            'size-4',
                                            option.value === timezone
                                                ? 'opacity-100'
                                                : 'opacity-0',
                                        )}
                                    />
                                    <span className="truncate">
                                        {option.label}
                                        {option.value === browserTimezone && (
                                            <span className="text-slate-400 dark:text-slate-500">
                                                {' '}
                                                (yours)
                                            </span>
                                        )}
                                    </span>
                                </CommandItem>
                            ))}
                        </CommandGroup>
                    </CommandList>
                </Command>
            </PopoverContent>
        </Popover>
    );
}
