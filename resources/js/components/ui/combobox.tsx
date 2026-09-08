import { CheckIcon, ChevronsUpDownIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { useMemo, useState } from 'react';
import { Button } from '@/components/ui/button';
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
import { cn } from '@/lib/utils';

export type ComboboxOption = {
    value: string;
    label: string;
    icon?: ReactNode;
};

export type ComboboxGroup = {
    heading: string;
    options: ComboboxOption[];
};

export type ComboboxProps = Readonly<{
    label: string;
    allLabel: string;
    value: string | null;
    groups: ComboboxGroup[];
    onChange: (value: string | null) => void;
    className?: string;
    size?: 'default' | 'sm';
}>;

export function Combobox({
    label,
    allLabel,
    value,
    groups,
    onChange,
    className,
    size = 'default',
}: ComboboxProps) {
    const [open, setOpen] = useState(false);

    const selectedOption = useMemo(
        () =>
            value === null
                ? null
                : (groups
                      .flatMap((group) => group.options)
                      .find((option) => option.value === value) ?? null),
        [groups, value],
    );

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <Button
                    variant="outline"
                    size={size}
                    role="combobox"
                    aria-expanded={open}
                    aria-label={label}
                    className={cn(
                        'w-full justify-between font-normal sm:w-48',
                        className,
                    )}
                >
                    <span className="flex min-w-0 items-center gap-2">
                        {selectedOption?.icon}
                        <span className="truncate">
                            {selectedOption?.label ?? allLabel}
                        </span>
                    </span>
                    <ChevronsUpDownIcon className="ml-2 size-4 shrink-0 opacity-50" />
                </Button>
            </PopoverTrigger>
            <PopoverContent className="w-56 p-0" align="start">
                <Command>
                    <CommandInput placeholder={`Search ${label.toLowerCase()}...`} />
                    <CommandList>
                        <CommandEmpty>No results found.</CommandEmpty>
                        <CommandGroup>
                            <CommandItem
                                className="flex items-center justify-between"
                                value={allLabel}
                                onSelect={() => {
                                    onChange(null);
                                    setOpen(false);
                                }}
                            >
                                {allLabel}
                                <CheckIcon
                                    className={cn(
                                        'ml-2 size-4 shrink-0',
                                        value === null ? 'opacity-100' : 'opacity-0',
                                    )}
                                />
                            </CommandItem>
                        </CommandGroup>
                        {groups.map((group) => (
                            <CommandGroup key={group.heading} heading={group.heading}>
                                {group.options.map((option) => (
                                    <CommandItem
                                        className="flex items-center justify-between gap-2"
                                        key={option.value}
                                        value={option.label}
                                        onSelect={() => {
                                            onChange(option.value);
                                            setOpen(false);
                                        }}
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
                                                value === option.value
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
