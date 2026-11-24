import { useTranslation } from 'react-i18next';
import PeoplePicker from '@/components/dashboard/team/people-picker';
import { Button } from '@/components/ui/button';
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
    readonly onClear: () => void;
};

const PICKER_CLASSES = 'h-9 w-auto max-w-56 gap-0 sm:w-auto';

export default function TeamFilters({
    filters,
    personOptions,
    projectOptions,
    roleOptions,
    onPeopleChange,
    onProjectsChange,
    onRolesChange,
    onClear,
}: Props) {
    const { t } = useTranslation();
    const hasFilters =
        filters.people.length > 0 ||
        filters.projects.length > 0 ||
        filters.roles.length > 0;

    return (
        <>
            <PeoplePicker
                value={filters.people}
                personOptions={personOptions}
                onChange={onPeopleChange}
            />
            <MultiCombobox
                label={t('dashboard.filters.project')}
                allLabel={t('dashboard.filters.allProjects')}
                value={filters.projects}
                groups={[
                    {
                        heading: t('dashboard.filters.projects'),
                        options: [...projectOptions],
                    },
                ]}
                onChange={onProjectsChange}
                size="sm"
                className={PICKER_CLASSES}
            />
            <MultiCombobox
                label={t('dashboard.filters.role')}
                allLabel={t('dashboard.filters.allRoles')}
                value={filters.roles}
                groups={[
                    {
                        heading: t('dashboard.filters.roles'),
                        options: [...roleOptions],
                    },
                ]}
                onChange={onRolesChange}
                size="sm"
                className={PICKER_CLASSES}
            />
            {hasFilters ? (
                <Button variant="ghost" size="sm" onClick={onClear}>
                    {t('dashboard.filters.clear')}
                </Button>
            ) : null}
        </>
    );
}
