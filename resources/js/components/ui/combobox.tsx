import { CheckIcon, ChevronDownIcon, ChevronsUpDownIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useId, useMemo, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Checkbox } from '@/components/ui/checkbox';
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
import TruncatedText from '@/components/truncated-text';
import { usePortalContainer } from '@/hooks/use-portal-container';
import { cn } from '@/lib/utils';

export type ComboboxOption = {
    value: string;
    label: string;
    description?: string;
    icon?: ReactNode;
};

export type ComboboxGroup = {
    heading: string;
    options: ComboboxOption[];
};

export type ComboboxProps = Readonly<{
    label: string;
    /** Label of the option that clears the value; leave it out when a value is required. */
    allLabel?: string;
    placeholder?: string;
    emptyText?: string;
    value: string | null;
    groups: ComboboxGroup[];
    onChange: (value: string | null) => void;
    className?: string;
    contentClassName?: string;
    size?: 'default' | 'sm';
    triggerIcon?: ReactNode;
    disabled?: boolean;
    chevronDown?: boolean;
    id?: string;
    invalid?: boolean;
    /** Set inside a modal dialog, whose scroll lock otherwise blocks wheel scrolling of the list. */
    modal?: boolean;
}>;

export function Combobox({
    label,
    allLabel,
    placeholder = allLabel ?? '',
    emptyText,
    value,
    groups,
    onChange,
    className,
    contentClassName,
    size = 'default',
    triggerIcon,
    disabled,
    chevronDown = false,
    id,
    invalid,
    modal,
}: ComboboxProps) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const contentId = useId();
    const portalContainer = usePortalContainer();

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
        <Popover open={open} onOpenChange={setOpen} modal={modal}>
            <PopoverTrigger asChild>
                <button
                    id={id}
                    type="button"
                    aria-invalid={invalid || undefined}
                    data-slot="select-trigger"
                    data-size={size}
                    role="combobox"
                    aria-expanded={open}
                    aria-controls={open ? contentId : undefined}
                    aria-label={label}
                    disabled={disabled}
                    className={cn(
                        'select',
                        size === 'sm' && 'select-sm',
                        'justify-between font-normal',
                        selectedOption === null && 'text-muted-foreground',
                        className,
                    )}
                >
                    <span className="flex min-w-0 items-center gap-2">
                        {triggerIcon ?? selectedOption?.icon}
                        <TruncatedText
                            text={selectedOption?.label ?? placeholder}
                            />
                    </span>
                    {chevronDown ? (
                        <ChevronDownIcon className="ml-2 size-4 shrink-0 opacity-50" />
                    ) : (
                        <ChevronsUpDownIcon className="ml-2 size-4 shrink-0 opacity-50" />
                    )}
                </button>
            </PopoverTrigger>
            <PopoverContent
                id={contentId}
                className={cn('w-56 p-0', contentClassName)}
                align="start"
                container={portalContainer}
            >
                <Command>
                    <CommandInput
                        placeholder={t('Search {{label}}…', {
                            label: label.toLowerCase(),
                        })}
                    />
                    <CommandList>
                        <CommandEmpty>
                            {emptyText ?? t('No results found.')}
                        </CommandEmpty>
                        {allLabel !== undefined && (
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
                        )}
                        {groups.map((group) => (
                            <CommandGroup key={group.heading} heading={group.heading}>
                                {group.options.map((option) => (
                                    <CommandItem
                                        className="flex items-center justify-between gap-2"
                                        key={option.value}
                                        value={option.value}
                                        keywords={
                                            option.description === undefined
                                                ? [option.label]
                                                : [option.label, option.description]
                                        }
                                        onSelect={() => {
                                            onChange(option.value);
                                            setOpen(false);
                                        }}
                                    >
                                        <div className="flex min-w-0 flex-1 items-center gap-1">
                                            {option.icon}
                                            <div className="flex min-w-0 flex-col">
                                                <TruncatedText text={option.label} />
                                                {option.description === undefined ? null : (
                                                    <p className="truncate text-xs text-muted-foreground">
                                                        {option.description}
                                                    </p>
                                                )}
                                            </div>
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

export type MultiComboboxProps = Readonly<{
    label: string;
    placeholder: string;
    value: string[];
    options: ComboboxOption[];
    onChange: (value: string[]) => void;
    className?: string;
    size?: 'default' | 'sm';
}>;

export function MultiCombobox({
    label,
    placeholder,
    value,
    options,
    onChange,
    className,
    size = 'default',
}: MultiComboboxProps) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const contentId = useId();
    const portalContainer = usePortalContainer();
    const [localValue, setLocalValue] = useState(value);
    const onChangeRef = useRef(onChange);
    const commitTimeout = useRef<ReturnType<typeof setTimeout> | undefined>(
        undefined,
    );

    useEffect(() => {
        onChangeRef.current = onChange;
    }, [onChange]);

    useEffect(() => {
        setLocalValue(value);
    }, [value]);

    useEffect(() => () => clearTimeout(commitTimeout.current), []);

    const selectedOptions = useMemo(
        () => options.filter((option) => localValue.includes(option.value)),
        [options, localValue],
    );

    function toggle(optionValue: string) {
        setLocalValue((current) => {
            const next = current.includes(optionValue)
                ? current.filter((selected) => selected !== optionValue)
                : [...current, optionValue];

            clearTimeout(commitTimeout.current);
            commitTimeout.current = setTimeout(() => {
                onChangeRef.current(next);
            }, 400);

            return next;
        });
    }

    let triggerLabel = placeholder;

    if (selectedOptions.length === 1) {
        triggerLabel = selectedOptions[0].label;
    } else if (selectedOptions.length > 1) {
        triggerLabel = t('{{count}} selected', {
            count: selectedOptions.length,
        });
    }

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <button
                    type="button"
                    data-slot="select-trigger"
                    data-size={size}
                    role="combobox"
                    aria-expanded={open}
                    aria-controls={open ? contentId : undefined}
                    aria-label={label}
                    className={cn(
                        'select',
                        size === 'sm' && 'select-sm',
                        'justify-between font-normal',
                        selectedOptions.length === 0 && 'text-muted-foreground',
                        className,
                    )}
                >
                    <TruncatedText text={triggerLabel} />
                    <ChevronsUpDownIcon className="ml-2 size-4 shrink-0 opacity-50" />
                </button>
            </PopoverTrigger>
            <PopoverContent
                id={contentId}
                className="w-56 p-0"
                align="start"
                container={portalContainer}
            >
                <Command>
                    <CommandInput
                        placeholder={t('Search {{label}}…', {
                            label: label.toLowerCase(),
                        })}
                    />
                    <CommandList>
                        <CommandEmpty>
                            {t('No results found.')}
                        </CommandEmpty>
                        <CommandGroup>
                            {options.map((option) => (
                                <CommandItem
                                    className="flex items-center gap-2"
                                    key={option.value}
                                    value={option.value}
                                    keywords={[option.label]}
                                    onSelect={() => toggle(option.value)}
                                >
                                    <Checkbox
                                        checked={localValue.includes(
                                            option.value,
                                        )}
                                        className="pointer-events-none"
                                    />
                                    {option.icon}
                                    <TruncatedText text={option.label} />
                                </CommandItem>
                            ))}
                        </CommandGroup>
                    </CommandList>
                </Command>
            </PopoverContent>
        </Popover>
    );
}
