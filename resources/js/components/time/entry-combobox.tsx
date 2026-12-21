import { CheckIcon, ChevronDownIcon, PlusIcon } from 'lucide-react';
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
import { cn } from '@/lib/utils';

export type EntryComboboxOption = {
    value: string;
    label: string;
};

type Props = {
    readonly options: readonly EntryComboboxOption[];
    readonly value: string | null;
    readonly placeholder: string;
    readonly emptyText: string;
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
    emptyText,
    onChange,
    onCreate,
    createLabel,
    disabled = false,
    invalid = false,
    ariaLabel,
}: Props) {
    const { t } = useTranslation();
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
                    className={cn(
                        'select h-10 w-full min-w-0 text-left',
                        invalid && 'border-destructive',
                    )}
                >
                    <TruncatedText
                        text={selected?.label ?? placeholder}
                        className={cn(
                            'truncate',
                            selected === null && 'text-muted-foreground',
                        )}
                    />
                    <ChevronDownIcon className="size-4 shrink-0 text-muted-foreground" />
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
                        maxLength={255}
                    />
                    <CommandList>
                        {!canCreate && <CommandEmpty>{emptyText}</CommandEmpty>}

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
                                    <TruncatedText text={option.label} />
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
                                    <span className="truncate">
                                        {createLabel?.(trimmed) ??
                                            t('Create "{{value}}"', {
                                                value: trimmed,
                                            })}
                                    </span>
                                </CommandItem>
                            </CommandGroup>
                        )}
                    </CommandList>
                </Command>
            </PopoverContent>
        </Popover>
    );
}
