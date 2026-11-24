import { FolderKanban, User, Users } from 'lucide-react';
import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';
import { Combobox } from '@/components/ui/combobox';
import type { ComboboxGroup, ComboboxOption } from '@/components/ui/combobox';
import { cn } from '@/lib/utils';
import type { ProjectOption } from '@/types/projects';
import type {
    ReportFilters as Filters,
    ReportPersonOption,
    ReportPersonOptionGroups,
    TeamOption,
} from '@/types/reports';

type Props = {
    readonly filters: Readonly<Filters>;
    readonly teamOptions: readonly TeamOption[];
    readonly personOptions: Readonly<ReportPersonOptionGroups>;
    readonly projectOptions: readonly ProjectOption[];
    readonly onTeamChange: (team: string | null) => void;
    readonly onPersonChange: (person: string | null) => void;
    readonly onProjectChange: (project: string | null) => void;
};

const PICKER_CLASSES =
    'h-10 w-full min-w-0 gap-2 rounded-xl px-3.5 text-[13px] font-semibold text-foreground sm:w-auto sm:max-w-56';

function personOption(option: ReportPersonOption): ComboboxOption {
    return {
        value: option.value,
        label: option.label,
        description: option.role ?? undefined,
    };
}

export default function ReportFilters({
    filters,
    teamOptions,
    personOptions,
    projectOptions,
    onTeamChange,
    onPersonChange,
    onProjectChange,
}: Props) {
    const { t } = useTranslation();

    const teamGroups = useMemo<ComboboxGroup[]>(
        () => [
            {
                heading: t('reports.filters.groups.teams'),
                options: teamOptions.map((option) => ({
                    value: option.value,
                    label: option.label,
                    description: t('reports.filters.teamSize', {
                        count: option.count,
                    }),
                })),
            },
        ],
        [teamOptions, t],
    );

    const personGroups = useMemo<ComboboxGroup[]>(
        () => [
            {
                heading: t('reports.filters.groups.people'),
                options: personOptions.active.map(personOption),
            },
            ...(personOptions.deactivated.length > 0
                ? [
                      {
                          heading: t('reports.filters.groups.deactivated'),
                          options: personOptions.deactivated.map(personOption),
                      },
                  ]
                : []),
        ],
        [personOptions, t],
    );

    const projectGroups = useMemo<ComboboxGroup[]>(
        () => [
            {
                heading: t('reports.filters.groups.projects'),
                options: [...projectOptions],
            },
        ],
        [projectOptions, t],
    );

    return (
        <>
            <Combobox
                label={t('reports.filters.team')}
                triggerIcon={<Users aria-hidden="true" />}
                allLabel={t('reports.filters.allTeams')}
                value={filters.teams[0] ?? null}
                groups={teamGroups}
                onChange={onTeamChange}
                size="sm"
                chevronDown
                className={PICKER_CLASSES}
            />
            <Combobox
                label={t('reports.filters.person')}
                triggerIcon={<User aria-hidden="true" />}
                allLabel={t('reports.filters.allPeople')}
                value={filters.people[0] ?? null}
                groups={personGroups}
                onChange={onPersonChange}
                size="sm"
                chevronDown
                className={PICKER_CLASSES}
            />
            <Combobox
                label={t('reports.filters.project')}
                triggerIcon={<FolderKanban aria-hidden="true" />}
                allLabel={t('reports.filters.allProjects')}
                value={filters.projects[0] ?? null}
                groups={projectGroups}
                onChange={onProjectChange}
                size="sm"
                chevronDown
                className={cn(PICKER_CLASSES, 'max-sm:col-span-2')}
            />
        </>
    );
}
