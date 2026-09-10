import { useMemo } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Combobox } from '@/components/ui/combobox';
import type { ComboboxGroup, ComboboxOption } from '@/components/ui/combobox';
import UserAvatar from '@/components/user-avatar';
import type { DashboardFilters, PersonOptionGroups } from '@/types/dashboard';
import type { PersonOption, RoleOption } from '@/types/members';
import type { ProjectOption } from '@/types/projects';

type DashboardFilterBarProps = Readonly<{
    filters: DashboardFilters;
    projectOptions: ProjectOption[];
    roleOptions: RoleOption[];
    personOptions: PersonOptionGroups;
    canFilterByPerson: boolean;
    canFilterByRole: boolean;
    onFilterChange: (key: keyof DashboardFilters, value: string | null) => void;
    onClearFilters: () => void;
    daysLabel: string;
}>;

export default function DashboardFilterBar({
    filters,
    projectOptions,
    roleOptions,
    personOptions,
    canFilterByPerson,
    canFilterByRole,
    onFilterChange,
    onClearFilters,
    daysLabel,
}: DashboardFilterBarProps) {
    const hasActiveFilters =
        filters.project !== null ||
        (canFilterByRole && filters.role !== null) ||
        (canFilterByPerson && filters.person !== null);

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
        <Card>
            <CardContent className="flex flex-col items-stretch gap-4 @min-[640px]:flex-row @min-[640px]:items-start @min-[640px]:justify-between">
                <div className="grid grid-cols-1 gap-4 @min-[480px]:grid-cols-2 @min-[640px]:flex @min-[640px]:flex-row @min-[640px]:flex-wrap @min-[640px]:items-center">
                    <Combobox
                        label="Project"
                        allLabel="All projects"
                        value={filters.project}
                        groups={[
                            { heading: 'Projects', options: projectOptions },
                        ]}
                        onChange={(value) => onFilterChange('project', value)}
                        size="sm"
                        className="@min-[640px]:w-48"
                    />

                    {canFilterByRole && (
                        <Combobox
                            label="Role"
                            allLabel="All roles"
                            value={filters.role}
                            groups={[
                                { heading: 'Roles', options: roleOptions },
                            ]}
                            onChange={(value) => onFilterChange('role', value)}
                            size="sm"
                            className="@min-[640px]:w-48"
                        />
                    )}

                    {canFilterByPerson && (
                        <Combobox
                            label="Member"
                            allLabel="All members"
                            value={filters.person}
                            groups={personGroups}
                            onChange={(value) =>
                                onFilterChange('person', value)
                            }
                            size="sm"
                            className="@min-[640px]:w-48"
                        />
                    )}

                    {hasActiveFilters && (
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={onClearFilters}
                        >
                            Clear filters
                        </Button>
                    )}
                </div>

                <Badge
                    className="rounded-md text-sm font-normal text-muted-foreground"
                    variant="secondary"
                >
                    {daysLabel}
                </Badge>
            </CardContent>
        </Card>
    );
}
