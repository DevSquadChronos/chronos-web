import PeoplePicker from '@/components/dashboard/team/people-picker';
import { MultiCombobox } from '@/components/ui/multi-combobox';
import type {
    PersonOptionGroups,
    TeamDashboardFilters,
} from '@/types/dashboard';
import type { RoleOption } from '@/types/members';
import type { ProjectOption } from '@/types/projects';

type Props = {
    readonly filters: Readonly<TeamDashboardFilters>;
    readonly personOptions: Readonly<PersonOptionGroups>;
    readonly projectOptions: readonly ProjectOption[];
    readonly roleOptions: readonly RoleOption[];
    readonly onPeopleChange: (people: string[]) => void;
    readonly onProjectsChange: (projects: string[]) => void;
    readonly onRolesChange: (roles: string[]) => void;
};

const PICKER_CLASSES =
    'h-10 w-full gap-0 @min-[640px]:w-36 @min-[640px]:shrink-0';

export default function TeamFilters({
    filters,
    personOptions,
    projectOptions,
    roleOptions,
    onPeopleChange,
    onProjectsChange,
    onRolesChange,
}: Props) {
    return (
        <>
            <PeoplePicker
                value={filters.people}
                personOptions={personOptions}
                onChange={onPeopleChange}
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
            <MultiCombobox
                label="Role"
                allLabel="All roles"
                value={filters.roles}
                groups={[{ heading: 'Roles', options: [...roleOptions] }]}
                onChange={onRolesChange}
                size="sm"
                className={PICKER_CLASSES}
            />
        </>
    );
}
