import { CheckIcon, ChevronsUpDownIcon } from 'lucide-react';
import { useMemo, useState } from 'react';
import type { ComboboxGroup } from '@/components/ui/combobox';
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

export type MultiComboboxProps = Readonly<{
    label: string;
    allLabel: string;
    value: string[];
    groups: ComboboxGroup[];
    onChange: (values: string[]) => void;
    className?: string;
    size?: 'default' | 'sm';
    selectedLabel?: (count: number) => string;
}>;

function defaultSelectedLabel(count: number): string {
    return `${count} selected`;
}

export function MultiCombobox({
    label,
    allLabel,
    value,
    groups,
    onChange,
    className,
    size = 'default',
    selectedLabel = defaultSelectedLabel,
}: MultiComboboxProps) {
    const [open, setOpen] = useState(false);
    const portalContainer = usePortalContainer();

    const allOptions = useMemo(
        () => groups.flatMap((group) => group.options),
        [groups],
    );

    const triggerLabel = useMemo(() => {
        if (value.length === 0) {
            return allLabel;
        }

        if (value.length === 1) {
            return (
                allOptions.find((option) => option.value === value[0])
                    ?.label ?? allLabel
            );
        }

        return selectedLabel(value.length);
    }, [allLabel, allOptions, selectedLabel, value]);

    const toggle = (optionValue: string): void => {
        onChange(
            value.includes(optionValue)
                ? value.filter((selected) => selected !== optionValue)
                : [...value, optionValue],
        );
    };

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <button
                    type="button"
                    data-slot="select-trigger"
                    data-size={size}
                    role="combobox"
                    aria-expanded={open}
                    aria-label={label}
                    className={cn(
                        'select',
                        size === 'sm' && 'select-sm',
                        'w-full justify-between font-normal sm:w-48',
                        value.length === 0 && 'text-slate-400',
                        className,
                    )}
                >
                    <span className="truncate">{triggerLabel}</span>
                    <ChevronsUpDownIcon className="ml-2 size-4 shrink-0 opacity-50" />
                </button>
            </PopoverTrigger>
            <PopoverContent
                className="w-56 p-0"
                align="start"
                container={portalContainer}
            >
                <Command>
                    <CommandInput
                        placeholder={`Search ${label.toLowerCase()}...`}
                    />
                    <CommandList>
                        <CommandEmpty>No results found.</CommandEmpty>
                        <CommandGroup>
                            <CommandItem
                                className="flex items-center justify-between"
                                value={allLabel}
                                onSelect={() => {
                                    onChange([]);
                                    setOpen(false);
                                }}
                            >
                                {allLabel}
                                <CheckIcon
                                    className={cn(
                                        'ml-2 size-4 shrink-0',
                                        value.length === 0
                                            ? 'opacity-100'
                                            : 'opacity-0',
                                    )}
                                />
                            </CommandItem>
                        </CommandGroup>
                        {groups.map((group) => (
                            <CommandGroup
                                key={group.heading}
                                heading={group.heading}
                            >
                                {group.options.map((option) => (
                                    <CommandItem
                                        className="flex items-center justify-between gap-2"
                                        key={option.value}
                                        value={option.label}
                                        onSelect={() => toggle(option.value)}
                                    >
                                        <div className="flex min-w-0 flex-1 items-center gap-1">
                                            {option.icon}
                                            <p className="truncate">
                                                {option.label}
                                            </p>
                                        </div>

                                        <CheckIcon
                                            className={cn(
                                                'ml-2 size-4 shrink-0',
                                                value.includes(option.value)
                                                    ? 'opacity-100'
                                                    : 'opacity-0',
                                            )}
                                        />
                                    </CommandItem>
                                ))}
                            </CommandGroup>
                        ))}
                    </CommandList>
                </Command>
            </PopoverContent>
        </Popover>
    );
}
