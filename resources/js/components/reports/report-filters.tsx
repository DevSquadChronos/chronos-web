import { FolderKanban, User, Users } from 'lucide-react';
import { useMemo } from 'react';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import type { ComboboxGroup, ComboboxOption } from '@/components/ui/combobox';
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
    readonly onClear: () => void;
};

const PICKER_CLASSES =
    'h-10 w-auto max-w-56 gap-0 rounded-full bg-card px-4 font-medium text-foreground sm:w-auto';

function personOption(option: ReportPersonOption): ComboboxOption {
    return {
        value: option.value,
        label: option.label,
        description: option.role ?? undefined,
    };
}

function teamOption(option: TeamOption): ComboboxOption {
    return {
        value: option.value,
        label: option.label,
        description: `${option.count} ${option.count === 1 ? 'person' : 'people'}`,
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
    onClear,
}: Props) {
    const teamGroups = useMemo<ComboboxGroup[]>(
        () => [
            {
                heading: 'Teams',
                options: teamOptions.map(teamOption),
            },
        ],
        [teamOptions],
    );

    const personGroups = useMemo<ComboboxGroup[]>(
        () => [
            {
                heading: 'People',
                options: personOptions.active.map(personOption),
            },
            ...(personOptions.deactivated.length > 0
                ? [
                      {
                          heading: 'Deactivated',
                          options: personOptions.deactivated.map(personOption),
                      },
                  ]
                : []),
        ],
        [personOptions],
    );

    const projectGroups = useMemo<ComboboxGroup[]>(
        () => [{ heading: 'Projects', options: [...projectOptions] }],
        [projectOptions],
    );

    const hasFilters =
        filters.teams.length > 0 ||
        filters.people.length > 0 ||
        filters.projects.length > 0;

    return (
        <>
            <Combobox
                label="Team"
                allLabel="All teams"
                value={filters.teams[0] ?? null}
                groups={teamGroups}
                onChange={onTeamChange}
                icon={Users}
                size="sm"
                className={PICKER_CLASSES}
            />
            <Combobox
                label="Person"
                allLabel="All people"
                value={filters.people[0] ?? null}
                groups={personGroups}
                onChange={onPersonChange}
                icon={User}
                size="sm"
                className={PICKER_CLASSES}
            />
            <Combobox
                label="Project"
                allLabel="All projects"
                value={filters.projects[0] ?? null}
                groups={projectGroups}
                onChange={onProjectChange}
                icon={FolderKanban}
                size="sm"
                className={PICKER_CLASSES}
            />
            {hasFilters ? (
                <Button variant="ghost" size="sm" onClick={onClear}>
                    Clear filters
                </Button>
            ) : null}
        </>
    );
}
