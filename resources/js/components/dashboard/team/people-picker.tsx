import { Command as CommandPrimitive } from 'cmdk';
import { ChevronDown, Search, X } from 'lucide-react';
import type { KeyboardEvent } from 'react';
import { useLayoutEffect, useMemo, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
import {
    Popover,
    PopoverAnchor,
    PopoverContent,
} from '@/components/ui/popover';
import UserAvatar from '@/components/user-avatar';
import { usePortalContainer } from '@/hooks/use-portal-container';
import { AVATAR_INITIALS_CLASSES } from '@/lib/dashboard';
import { cn } from '@/lib/utils';
import type { PersonOptionGroups } from '@/types/dashboard';

type Props = {
    readonly value: readonly string[];
    readonly personOptions: Readonly<PersonOptionGroups>;
    readonly onChange: (people: string[]) => void;
};

function matchesName(
    _value: string,
    search: string,
    keywords?: string[],
): number {
    const needle = search.toLowerCase();

    return keywords?.some((name) => name.toLowerCase().includes(needle))
        ? 1
        : 0;
}

export default function PeoplePicker({
    value,
    personOptions,
    onChange,
}: Props) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState('');
    const fieldRef = useRef<HTMLLabelElement>(null);
    const inputRef = useRef<HTMLInputElement>(null);
    const portalContainer = usePortalContainer();

    const people = useMemo(
        () =>
            new Map(
                [...personOptions.active, ...personOptions.deactivated].map(
                    (person) => [person.value, person],
                ),
            ),
        [personOptions],
    );

    const groups = [
        {
            heading: t('dashboard.people.active'),
            options: personOptions.active,
        },
        {
            heading: t('dashboard.people.deactivated'),
            options: personOptions.deactivated,
        },
    ]
        .map((group) => ({
            ...group,
            options: group.options.filter(
                (person) => !value.includes(person.value),
            ),
        }))
        .filter((group) => group.options.length > 0);

    useLayoutEffect(() => {
        const input = inputRef.current;

        if (input === null || fieldRef.current === null) {
            return;
        }

        fieldRef.current.htmlFor = input.id;
        input.setAttribute('aria-expanded', String(open));
    }, [open]);

    const changeOpen = (next: boolean) => {
        setOpen(next);

        if (!next) {
            setSearch('');
        }
    };

    const pick = (person: string) => {
        onChange([...value, person]);
        setSearch('');
    };

    const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'ArrowDown' && !open) {
            setOpen(true);
        }

        if (event.key === 'Backspace' && search === '' && value.length > 0) {
            onChange(value.slice(0, -1));
        }
    };

    const hasChips = value.length > 0;

    return (
        <Command
            label={t('dashboard.people.label')}
            filter={matchesName}
            className="h-auto w-[380px] max-w-full overflow-visible rounded-none bg-transparent text-foreground"
        >
            <Popover open={open} onOpenChange={changeOpen}>
                <PopoverAnchor asChild>
                    <label
                        ref={fieldRef}
                        className={cn(
                            'flex min-h-10 w-full cursor-text items-center gap-1.5 rounded-full border border-input bg-card px-3 transition-[border-color,box-shadow] hover:border-ring',
                            hasChips && 'py-1.5',
                            open && 'border-ring ring-3 ring-ring/25',
                        )}
                    >
                        <Search
                            aria-hidden="true"
                            className="size-4 shrink-0 text-muted-foreground"
                        />
                        <span className="flex min-w-0 flex-1 flex-wrap items-center gap-1.5">
                            {value.map((id) => {
                                const name = people.get(id)?.label ?? '';

                                return (
                                    <span
                                        key={id}
                                        className="inline-flex h-6 max-w-full items-center gap-1 rounded-full bg-accent pr-1.5 pl-2.5 text-xs font-semibold text-tekhelet dark:text-thistle"
                                    >
                                        <span className="truncate">{name}</span>
                                        <button
                                            type="button"
                                            aria-label={t(
                                                'dashboard.people.remove',
                                                {
                                                    name,
                                                },
                                            )}
                                            onClick={() =>
                                                onChange(
                                                    value.filter(
                                                        (person) =>
                                                            person !== id,
                                                    ),
                                                )
                                            }
                                            className="flex shrink-0 rounded-full focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        >
                                            <X
                                                aria-hidden="true"
                                                className="size-3"
                                            />
                                        </button>
                                    </span>
                                );
                            })}
                            <CommandPrimitive.Input
                                ref={inputRef}
                                value={search}
                                onValueChange={(next) => {
                                    setSearch(next);
                                    setOpen(true);
                                }}
                                onClick={() => setOpen(true)}
                                onKeyDown={onKeyDown}
                                placeholder={
                                    hasChips
                                        ? undefined
                                        : t('dashboard.people.allPeople', {
                                              count: personOptions.active
                                                  .length,
                                          })
                                }
                                className="h-5 min-w-0 flex-[1_0_80px] bg-transparent text-sm/5 font-medium text-foreground outline-none placeholder:text-muted-foreground"
                            />
                        </span>
                        <ChevronDown
                            aria-hidden="true"
                            className={cn(
                                'size-4 shrink-0 text-muted-foreground transition-transform motion-reduce:transition-none',
                                open && 'rotate-180',
                            )}
                        />
                    </label>
                </PopoverAnchor>
                <PopoverContent
                    align="start"
                    container={portalContainer}
                    className="w-(--radix-popover-trigger-width) rounded-2xl border-divider p-1.5 shadow-[0_24px_56px_-20px_rgb(14_23_42/0.35),0_2px_8px_-2px_rgb(14_23_42/0.08)] dark:shadow-[0_24px_48px_-16px_rgb(0_0_0/0.6)]"
                    onOpenAutoFocus={(event) => event.preventDefault()}
                    onCloseAutoFocus={(event) => event.preventDefault()}
                    onMouseDown={(event) => event.preventDefault()}
                    onInteractOutside={(event) => {
                        if (fieldRef.current?.contains(event.target as Node)) {
                            event.preventDefault();
                        }
                    }}
                >
                    <CommandList className="max-h-[302px]">
                        <CommandEmpty className="px-3 py-2 text-[13px]/[18px] font-medium text-muted-foreground">
                            {t('dashboard.people.noMatch')}
                        </CommandEmpty>
                        {groups.map((group) => (
                            <CommandGroup
                                key={group.heading}
                                heading={
                                    groups.length > 1
                                        ? group.heading
                                        : undefined
                                }
                                className="p-0 [&_[cmdk-group-items]]:flex [&_[cmdk-group-items]]:flex-col [&_[cmdk-group-items]]:gap-0.5"
                            >
                                {group.options.map((person) => (
                                    <CommandItem
                                        key={person.value}
                                        value={person.value}
                                        keywords={[person.label]}
                                        onSelect={() => pick(person.value)}
                                        className="min-h-9 gap-2 rounded-lg px-2 py-0 text-sm/5 font-medium data-[selected=true]:bg-muted data-[selected=true]:text-foreground"
                                    >
                                        <UserAvatar
                                            user={{
                                                name: person.label,
                                                avatar: person.avatar,
                                            }}
                                            className="size-6"
                                            fallbackClassName={cn(
                                                AVATAR_INITIALS_CLASSES,
                                                'text-[10px]',
                                            )}
                                        />
                                        <span className="truncate">
                                            {person.label}
                                        </span>
                                    </CommandItem>
                                ))}
                            </CommandGroup>
                        ))}
                    </CommandList>
                </PopoverContent>
            </Popover>
        </Command>
    );
}
