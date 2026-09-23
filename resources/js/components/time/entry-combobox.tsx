import { CheckIcon, ChevronDownIcon, PlusIcon } from 'lucide-react';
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
import { cn } from '@/lib/utils';

export type EntryComboboxOption = {
    value: string;
    label: string;
};

type Props = {
    readonly options: readonly EntryComboboxOption[];
    readonly value: string | null;
    readonly placeholder: string;
    readonly onChange: (value: string | null) => void;
    readonly onCreate?: (label: string) => void;
    readonly createLabel?: (search: string) => string;
    readonly disabled?: boolean;
    readonly invalid?: boolean;
    readonly ariaLabel: string;
};

export default function EntryCombobox({
    options,
    value,
    placeholder,
    onChange,
    onCreate,
    createLabel,
    disabled = false,
    invalid = false,
    ariaLabel,
}: Props) {
    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState('');
    const portalContainer = usePortalContainer();

    const selected = useMemo(
        () => options.find((option) => option.value === value) ?? null,
        [options, value],
    );

    const trimmed = search.trim();

    const canCreate =
        onCreate !== undefined &&
        trimmed !== '' &&
        !options.some(
            (option) => option.label.toLowerCase() === trimmed.toLowerCase(),
        );

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <button
                    type="button"
                    disabled={disabled}
                    aria-label={ariaLabel}
                    aria-invalid={invalid}
                    className={cn(
                        'flex h-11 w-full items-center justify-between gap-1.5 rounded-lg border px-3 text-left text-sm shadow-xs',
                        'border-slate-300 bg-white text-slate-700',
                        'dark:border-slate-600 dark:bg-slate-900 dark:text-slate-200',
                        'focus-visible:border-indigo-600 focus-visible:ring-2 focus-visible:ring-indigo-600/20 focus-visible:outline-none',
                        'dark:focus-visible:border-indigo-400',
                        'disabled:cursor-not-allowed disabled:opacity-60',
                        invalid &&
                            'border-danger-500 aria-invalid:border-danger-500 dark:border-danger-400',
                    )}
                >
                    <span
                        className={cn(
                            'truncate',
                            selected === null &&
                                'text-slate-400 dark:text-slate-500',
                        )}
                    >
                        {selected?.label ?? placeholder}
                    </span>
                    <ChevronDownIcon className="size-4 shrink-0 text-slate-400" />
                </button>
            </PopoverTrigger>

            <PopoverContent
                container={portalContainer}
                align="start"
                className="w-(--radix-popover-trigger-width) p-0"
            >
                <Command>
                    <CommandInput
                        placeholder={placeholder}
                        value={search}
                        onValueChange={setSearch}
                    />
                    <CommandList>
                        {!canCreate && (
                            <CommandEmpty>No match found.</CommandEmpty>
                        )}

                        <CommandGroup>
                            {options.map((option) => (
                                <CommandItem
                                    key={option.value}
                                    value={option.label}
                                    onSelect={() => {
                                        onChange(option.value);
                                        setSearch('');
                                        setOpen(false);
                                    }}
                                >
                                    <CheckIcon
                                        className={cn(
                                            'size-4',
                                            option.value === value
                                                ? 'opacity-100'
                                                : 'opacity-0',
                                        )}
                                    />
                                    {option.label}
                                </CommandItem>
                            ))}
                        </CommandGroup>

                        {canCreate && (
                            <CommandGroup>
                                <CommandItem
                                    value={`create-${trimmed}`}
                                    onSelect={() => {
                                        onCreate?.(trimmed);
                                        setSearch('');
                                        setOpen(false);
                                    }}
                                >
                                    <PlusIcon className="size-4" />
                                    {createLabel?.(trimmed) ??
                                        `Create "${trimmed}"`}
                                </CommandItem>
                            </CommandGroup>
                        )}
                    </CommandList>
                </Command>
            </PopoverContent>
        </Popover>
    );
}
