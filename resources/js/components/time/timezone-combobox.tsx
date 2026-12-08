import { CheckIcon, ChevronsUpDownIcon, GlobeIcon } from 'lucide-react';
import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import TruncatedText from '@/components/truncated-text';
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
import type { TimezoneOption } from '@/lib/timezones';
import { cn } from '@/lib/utils';

type Props = {
    readonly id?: string;
    readonly value: string;
    readonly organizationTimezone?: string;
    readonly onValueChange: (value: string) => void;
    readonly disabled?: boolean;
    readonly className?: string;
};

const matchesSearch = (value: string, search: string): number =>
    value.toLowerCase().includes(search.trim().toLowerCase()) ? 1 : 0;

/**
 * Some browsers leave UTC out of Intl's zone list; the organization default
 * is UTC, so keep it selectable at the start of the +00:00 group.
 */
const withUtc = (): TimezoneOption[] => {
    const options = listTimezones();

    if (options.some((option) => option.value === 'UTC')) {
        return options;
    }

    const index = options.findIndex((option) => option.offsetMinutes >= 0);
    const utc = {
        value: 'UTC',
        label: describeTimezone('UTC'),
        offsetMinutes: 0,
    };

    return index === -1
        ? [...options, utc]
        : [...options.slice(0, index), utc, ...options.slice(index)];
};

export default function TimezoneCombobox({
    id,
    value,
    organizationTimezone,
    onValueChange,
    disabled = false,
    className,
}: Props) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const portalContainer = usePortalContainer();

    const browserTimezone = resolveBrowserTimezone();
    const options = useMemo(() => withUtc(), []);

    const organizationOption =
        organizationTimezone === undefined
            ? undefined
            : options.find((option) => option.value === organizationTimezone);

    const select = (next: string) => {
        setOpen(false);
        onValueChange(next);
    };

    const renderOption = (option: TimezoneOption, tag?: 'org') => (
        <CommandItem
            key={option.value}
            className="flex items-center justify-between gap-2"
            value={`${option.label} ${option.value}`}
            onSelect={() => select(option.value)}
        >
            <span className="flex-1 whitespace-nowrap">
                {option.label}
                {tag === 'org' ? (
                    <span className="text-slate-400 dark:text-slate-500">
                        {' '}
                        {t('(org)')}
                    </span>
                ) : (
                    option.value === browserTimezone && (
                        <span className="text-slate-400 dark:text-slate-500">
                            {' '}
                            {t('(yours)')}
                        </span>
                    )
                )}
            </span>
            <CheckIcon
                className={cn(
                    'ml-2 size-4 shrink-0',
                    option.value === value ? 'opacity-100' : 'opacity-0',
                )}
            />
        </CommandItem>
    );

    const trigger = (
        <button
            id={id}
            type="button"
            data-slot="select-trigger"
            role="combobox"
            aria-expanded={open}
            aria-label={t('Time zone')}
            disabled={disabled}
            className={cn(
                'select w-fit max-w-full justify-between font-normal disabled:cursor-not-allowed disabled:opacity-60',
                className,
            )}
        >
            <span className="flex min-w-0 items-center gap-2">
                <GlobeIcon className="size-4 shrink-0 text-slate-400" />
                <TruncatedText text={describeTimezone(value)} />
            </span>
            <ChevronsUpDownIcon className="ml-2 size-4 shrink-0 opacity-50" />
        </button>
    );

    if (disabled) {
        return trigger;
    }

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>{trigger}</PopoverTrigger>

            <PopoverContent
                container={portalContainer}
                align="start"
                className="w-auto max-w-[calc(100vw-2rem)] min-w-(--radix-popover-trigger-width) p-0"
            >
                <Command filter={matchesSearch}>
                    <CommandInput
                        placeholder={t('Search by city or time zone')}
                    />
                    <CommandList>
                        <CommandEmpty>{t('No time zone found.')}</CommandEmpty>
                        <CommandGroup>
                            {options
                                .filter(
                                    (option) =>
                                        option.value !== organizationTimezone,
                                )
                                .map((option) => renderOption(option))}
                        </CommandGroup>
                    </CommandList>
                    {organizationOption !== undefined && (
                        <CommandGroup className="border-t">
                            {renderOption(organizationOption, 'org')}
                        </CommandGroup>
                    )}
                </Command>
            </PopoverContent>
        </Popover>
    );
}
