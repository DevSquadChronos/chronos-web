import { FolderKanban, User, Users } from 'lucide-react';
import { useMemo } from 'react';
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

    return (
        <>
            <Combobox
                label="Team"
                triggerIcon={<Users aria-hidden="true" />}
                allLabel="All teams"
                value={filters.teams[0] ?? null}
                groups={teamGroups}
                onChange={onTeamChange}
                size="sm"
                chevronDown
                className={PICKER_CLASSES}
            />
            <Combobox
                label="Person"
                triggerIcon={<User aria-hidden="true" />}
                allLabel="All people"
                value={filters.people[0] ?? null}
                groups={personGroups}
                onChange={onPersonChange}
                size="sm"
                chevronDown
                className={PICKER_CLASSES}
            />
            <Combobox
                label="Project"
                triggerIcon={<FolderKanban aria-hidden="true" />}
                allLabel="All projects"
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
