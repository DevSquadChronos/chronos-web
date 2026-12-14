import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';
import type { ComboboxGroup, ComboboxOption } from '@/components/ui/combobox';
import { MultiCombobox } from '@/components/ui/multi-combobox';
import UserAvatar from '@/components/user-avatar';
import type { PersonOptionGroups } from '@/types/dashboard';
import type { PersonOption } from '@/types/members';

type Props = {
    readonly value: readonly string[];
    readonly personOptions: Readonly<PersonOptionGroups>;
    readonly onChange: (people: string[]) => void;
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

export default function PeoplePicker({
    value,
    personOptions,
    onChange,
}: Props) {
    const { t } = useTranslation();

    const groups: ComboboxGroup[] = useMemo(
        () =>
            [
                {
                    heading: t('Active'),
                    options: personOptions.active.map(toComboboxOption),
                },
                {
                    heading: t('Deactivated'),
                    options: personOptions.deactivated.map(toComboboxOption),
                },
            ].filter((group) => group.options.length > 0),
        [personOptions, t],
    );

    return (
        <MultiCombobox
            label={t('People to compare')}
            allLabel={t('All people ({{count}})', {
                count: personOptions.active.length,
            })}
            value={[...value]}
            groups={groups}
            onChange={onChange}
            selectedLabel={(count) => t('{{count}} people selected', { count })}
            size="sm"
            className="h-10 gap-0 @min-[640px]:w-56 @min-[640px]:shrink-0"
        />
    );
}
