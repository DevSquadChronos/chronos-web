import { useMemo } from 'react';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import type { ComboboxGroup, ComboboxOption } from '@/components/ui/combobox';
import UserAvatar from '@/components/user-avatar';
import type {
    DashboardFilters,
    PersonOption,
    PersonOptionGroups,
    ProjectOption,
} from '@/types/dashboard';
import type { RoleOption } from '@/types/members';

type DashboardFilterBarProps = Readonly<{
    filters: DashboardFilters;
    projectOptions: ProjectOption[];
    roleOptions: RoleOption[];
    personOptions: PersonOptionGroups;
    onFilterChange: (key: keyof DashboardFilters, value: string | null) => void;
    onClearFilters: () => void;
}>;

export default function DashboardFilterBar({
    filters,
    projectOptions,
    roleOptions,
    personOptions,
    onFilterChange,
    onClearFilters,
}: DashboardFilterBarProps) {
    const hasActiveFilters =
        filters.project !== null ||
        filters.role !== null ||
        filters.person !== null;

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

    const personGroups: ComboboxGroup[] = useMemo(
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
        <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
            <Combobox
                label="Project"
                allLabel="All projects"
                value={filters.project}
                groups={[{ heading: 'Projects', options: projectOptions }]}
                onChange={(value) => onFilterChange('project', value)}
            />

            <Combobox
                label="Role"
                allLabel="All roles"
                value={filters.role}
                groups={[{ heading: 'Roles', options: roleOptions }]}
                onChange={(value) => onFilterChange('role', value)}
            />

            <Combobox
                label="Person"
                allLabel="All people"
                value={filters.person}
                groups={personGroups}
                onChange={(value) => onFilterChange('person', value)}
            />

            {hasActiveFilters && (
                <Button variant="ghost" size="sm" onClick={onClearFilters}>
                    Clear filters
                </Button>
            )}
        </div>
    );
}
