import { useMemo } from 'react';
import type { ComboboxGroup, ComboboxOption } from '@/components/ui/combobox';
import { MultiCombobox } from '@/components/ui/multi-combobox';
import UserAvatar from '@/components/user-avatar';
import { cn } from '@/lib/utils';
import type { PersonOptionGroups } from '@/types/dashboard';
import type { PersonOption } from '@/types/members';

type Props = {
    readonly value: readonly string[];
    readonly personOptions: Readonly<PersonOptionGroups>;
    readonly onChange: (people: string[]) => void;
    readonly className?: string;
};

function toComboboxOption(person: PersonOption): ComboboxOption {
    return {
        value: person.value,
        label: person.label,
        icon: (
            <UserAvatar
                user={{ name: person.label, avatar: person.avatar }}
                size="sm"
            />
        ),
    };
}

function selectedLabel(count: number): string {
    return `${count} people selected`;
}

export default function PeoplePicker({
    value,
    personOptions,
    onChange,
    className,
}: Props) {
    const groups: ComboboxGroup[] = useMemo(
        () =>
            [
                {
                    heading: 'Active',
                    options: personOptions.active.map(toComboboxOption),
                },
                {
                    heading: 'Deactivated',
                    options: personOptions.deactivated.map(toComboboxOption),
                },
            ].filter((group) => group.options.length > 0),
        [personOptions],
    );

    return (
        <MultiCombobox
            label="People to compare"
            allLabel={`All people (${personOptions.active.length})`}
            value={[...value]}
            groups={groups}
            onChange={onChange}
            selectedLabel={selectedLabel}
            size="sm"
            className={cn(
                'h-10 gap-0 @min-[640px]:w-48 @min-[640px]:shrink-0',
                className,
            )}
        />
    );
}
