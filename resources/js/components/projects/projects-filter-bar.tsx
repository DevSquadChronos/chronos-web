import { Search } from 'lucide-react';
import { useMemo } from 'react';
import { Combobox, MultiCombobox } from '@/components/ui/combobox';
import type { ComboboxGroup, ComboboxOption } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import UserAvatar from '@/components/user-avatar';
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import type { PersonOption } from '@/types/members';
import type { ProjectsFilters } from '@/types/projects';

type Props = Readonly<{
    filters: ProjectsFilters;
    managerOptions: PersonOption[];
    memberOptions: PersonOption[];
    onFilterChange: (
        key: 'search' | 'manager' | 'members',
        value: string | string[] | null,
    ) => void;
}>;

export default function ProjectsFilterBar({
    filters,
    managerOptions,
    memberOptions,
    onFilterChange,
}: Props) {
    const [search, setSearch] = useDebouncedValue(
        filters.search ?? '',
        (value) => onFilterChange('search', value || null),
    );

    const toComboboxOption = (person: PersonOption): ComboboxOption => ({
        value: person.value,
        label: person.label,
        icon: (
            <UserAvatar
                user={{ name: person.label, avatar: person.avatar }}
                size="sm"
            />
        ),
    });

    const managerGroups: ComboboxGroup[] = useMemo(
        () => [
            {
                heading: 'Managers',
                options: managerOptions.map(toComboboxOption),
            },
        ],
        [managerOptions],
    );

    const memberComboboxOptions: ComboboxOption[] = useMemo(
        () => memberOptions.map(toComboboxOption),
        [memberOptions],
    );

    return (
        <div className="flex w-full flex-col gap-2 @min-[640px]:w-auto @min-[640px]:flex-row @min-[640px]:flex-wrap @min-[640px]:items-center">
            <Combobox
                label="Manager"
                allLabel="Manager"
                value={filters.manager}
                groups={managerGroups}
                onChange={(value) => onFilterChange('manager', value)}
                size="sm"
                className="w-full @min-[640px]:w-44 @min-[640px]:shrink-0"
            />

            <MultiCombobox
                label="Members"
                placeholder="Members"
                value={filters.members}
                options={memberComboboxOptions}
                onChange={(value) => onFilterChange('members', value)}
                size="sm"
                className="w-full @min-[640px]:w-44 @min-[640px]:shrink-0"
            />

            <Input
                size="sm"
                icon={<Search />}
                placeholder="Search projects…"
                value={search}
                onChange={(event) => setSearch(event.target.value)}
                className="w-full @min-[640px]:w-64 @min-[640px]:shrink-0"
            />
        </div>
    );
}
