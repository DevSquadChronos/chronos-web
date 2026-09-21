import { Search } from 'lucide-react';
import { useMemo } from 'react';
import { MultiCombobox } from '@/components/ui/combobox';
import type { ComboboxOption } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import UserAvatar from '@/components/user-avatar';
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import type { PersonOption } from '@/types/members';
import type { ProjectsFilters } from '@/types/projects';

type Props = Readonly<{
    filters: ProjectsFilters;
    memberOptions: PersonOption[];
    onFilterChange: (
        key: 'search' | 'members',
        value: string | string[] | null,
    ) => void;
}>;

export default function ProjectsFilterBar({
    filters,
    memberOptions,
    onFilterChange,
}: Props) {
    const [search, setSearch] = useDebouncedValue(
        filters.search ?? '',
        (value) => onFilterChange('search', value || null),
    );

    const memberComboboxOptions: ComboboxOption[] = useMemo(
        () =>
            memberOptions.map((person) => ({
                value: person.value,
                label: person.label,
                icon: (
                    <UserAvatar
                        user={{ name: person.label, avatar: person.avatar }}
                        size="sm"
                    />
                ),
            })),
        [memberOptions],
    );

    return (
        <div className="flex w-full flex-col gap-2 @min-[640px]:w-auto @min-[640px]:flex-row @min-[640px]:flex-wrap @min-[640px]:items-center">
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
