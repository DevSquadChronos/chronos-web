import { Search } from 'lucide-react';
import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Combobox, MultiCombobox } from '@/components/ui/combobox';
import type { ComboboxOption } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import UserAvatar from '@/components/user-avatar';
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import { cn } from '@/lib/utils';
import type { PersonOption } from '@/types/members';
import type { ProjectsFilters } from '@/types/projects';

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

const FILTER_CLASSES =
    'w-full pr-3 pl-4 font-medium @min-[640px]:w-[148px] @min-[640px]:shrink-0';

type Props = Readonly<{
    filters: ProjectsFilters;
    memberOptions: PersonOption[];
    managerOptions: PersonOption[];
    onFilterChange: (
        key: 'search' | 'members' | 'manager',
        value: string | string[] | null,
    ) => void;
}>;

export default function ProjectsFilterBar({
    filters,
    memberOptions,
    managerOptions,
    onFilterChange,
}: Props) {
    const { t } = useTranslation();
    const [search, setSearch] = useDebouncedValue(
        filters.search ?? '',
        (value) => {
            if ((value || null) !== filters.search) {
                onFilterChange('search', value || null);
            }
        },
    );
    const [appliedSearch, setAppliedSearch] = useState(filters.search);

    if (filters.search !== appliedSearch) {
        setAppliedSearch(filters.search);

        if (filters.search === null) {
            setSearch('');
        }
    }

    const memberComboboxOptions: ComboboxOption[] = useMemo(
        () => memberOptions.map(toComboboxOption),
        [memberOptions],
    );

    const managerComboboxOptions: ComboboxOption[] = useMemo(
        () => managerOptions.map(toComboboxOption),
        [managerOptions],
    );

    return (
        <div className="flex w-full flex-col gap-3 @min-[640px]:w-auto @min-[640px]:flex-row @min-[640px]:flex-wrap @min-[640px]:items-center">
            <Combobox
                label={t('projects.filters.manager')}
                allLabel={t('projects.filters.anyManager')}
                placeholder={t('projects.filters.manager')}
                value={filters.manager}
                groups={[
                    {
                        heading: t('projects.filters.managers'),
                        options: managerComboboxOptions,
                    },
                ]}
                onChange={(value) => onFilterChange('manager', value)}
                size="sm"
                className={cn(
                    FILTER_CLASSES,
                    filters.manager === null && 'text-muted-foreground',
                )}
            />

            <MultiCombobox
                label={t('projects.filters.members')}
                placeholder={t('projects.filters.members')}
                value={filters.members}
                options={memberComboboxOptions}
                onChange={(value) => onFilterChange('members', value)}
                size="sm"
                className={cn(
                    FILTER_CLASSES,
                    filters.members.length === 0 && 'text-muted-foreground',
                )}
            />

            <Input
                size="sm"
                icon={<Search />}
                placeholder={t('projects.filters.search')}
                aria-label={t('projects.filters.search')}
                value={search}
                onChange={(event) => setSearch(event.target.value)}
                className="w-full font-medium @min-[640px]:w-[260px] @min-[640px]:shrink-0"
            />
        </div>
    );
}
