import { useMemo } from 'react';
import { Button } from '@/components/ui/button';
import type { ComboboxGroup, ComboboxOption } from '@/components/ui/combobox';
import { MultiCombobox } from '@/components/ui/multi-combobox';
import UserAvatar from '@/components/user-avatar';
import type {
    PersonOptionGroups,
    TeamDashboardFilters,
} from '@/types/dashboard';
import type { PersonOption, RoleOption } from '@/types/members';
import type { ProjectOption } from '@/types/projects';

type Props = {
    readonly filters: Readonly<TeamDashboardFilters>;
    readonly personOptions: Readonly<PersonOptionGroups>;
    readonly projectOptions: readonly ProjectOption[];
    readonly roleOptions: readonly RoleOption[];
    readonly canFilterByRole: boolean;
    readonly onPeopleChange: (people: string[]) => void;
    readonly onProjectsChange: (projects: string[]) => void;
    readonly onRolesChange: (roles: string[]) => void;
    readonly onClear: () => void;
};

const PICKER_CLASSES = 'h-9 w-auto max-w-56 gap-0 sm:w-auto';

function toPersonOption(person: PersonOption): ComboboxOption {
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

function peopleLabel(count: number): string {
    return `${count} people`;
}

export default function TeamFilters({
    filters,
    personOptions,
    projectOptions,
    roleOptions,
    canFilterByRole,
    onPeopleChange,
    onProjectsChange,
    onRolesChange,
    onClear,
}: Props) {
    const personGroups: ComboboxGroup[] = useMemo(
        () =>
            [
                {
                    heading: 'Active',
                    options: personOptions.active.map(toPersonOption),
                },
                {
                    heading: 'Deactivated',
                    options: personOptions.deactivated.map(toPersonOption),
                },
            ].filter((group) => group.options.length > 0),
        [personOptions],
    );

    const hasFilters =
        filters.people.length > 0 ||
        filters.projects.length > 0 ||
        filters.roles.length > 0;

    return (
        <>
            <MultiCombobox
                label="People"
                allLabel={
                    personOptions.active.length > 0
                        ? `All people (${personOptions.active.length})`
                        : 'Select people'
                }
                selectedLabel={peopleLabel}
                value={filters.people}
                groups={personGroups}
                onChange={onPeopleChange}
                size="sm"
                className={PICKER_CLASSES}
            />
            <MultiCombobox
                label="Project"
                allLabel="All projects"
                value={filters.projects}
                groups={[{ heading: 'Projects', options: [...projectOptions] }]}
                onChange={onProjectsChange}
                size="sm"
                className={PICKER_CLASSES}
            />
            {canFilterByRole ? (
                <MultiCombobox
                    label="Role"
                    allLabel="All roles"
                    value={filters.roles}
                    groups={[{ heading: 'Roles', options: [...roleOptions] }]}
                    onChange={onRolesChange}
                    size="sm"
                    className={PICKER_CLASSES}
                />
            ) : null}
            {hasFilters ? (
                <Button variant="ghost" size="sm" onClick={onClear}>
                    Clear filters
                </Button>
            ) : null}
        </>
    );
}
