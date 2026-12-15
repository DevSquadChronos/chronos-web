import { useTranslation } from 'react-i18next';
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
    'h-10 w-full gap-0 @min-[640px]:w-48 @min-[640px]:shrink-0';

export default function TeamFilters({
    filters,
    personOptions,
    projectOptions,
    roleOptions,
    onPeopleChange,
    onProjectsChange,
    onRolesChange,
}: Props) {
    const { t } = useTranslation();

    return (
        <>
            <PeoplePicker
                value={filters.people}
                personOptions={personOptions}
                onChange={onPeopleChange}
            />
            <MultiCombobox
                label={t('Project')}
                allLabel={t('All projects')}
                value={filters.projects}
                groups={[
                    {
                        heading: t('Projects'),
                        options: [...projectOptions],
                    },
                ]}
                onChange={onProjectsChange}
                size="sm"
                className={PICKER_CLASSES}
            />
            <MultiCombobox
                label={t('Role')}
                allLabel={t('All roles')}
                value={filters.roles}
                groups={[
                    {
                        heading: t('Roles'),
                        options: [...roleOptions],
                    },
                ]}
                onChange={onRolesChange}
                size="sm"
                className={PICKER_CLASSES}
            />
        </>
    );
}
