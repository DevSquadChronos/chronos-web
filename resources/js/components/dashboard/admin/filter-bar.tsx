import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Combobox } from '@/components/ui/combobox';
import type { ComboboxGroup, ComboboxOption } from '@/components/ui/combobox';
import { MultiCombobox } from '@/components/ui/multi-combobox';
import UserAvatar from '@/components/user-avatar';
import type { DashboardFilters } from '@/types/admin-dashboard';
import type { PersonOptionGroups } from '@/types/dashboard';
import type { PersonOption, RoleOption } from '@/types/members';
import type { ProjectOption } from '@/types/projects';

type DashboardFilterBarProps = Readonly<{
    filters: DashboardFilters;
    projectOptions: ProjectOption[];
    roleOptions: RoleOption[];
    personOptions: PersonOptionGroups;
    canFilterByPerson: boolean;
    canFilterByRole: boolean;
    onFilterChange: (
        key: keyof DashboardFilters,
        value: string | string[] | null,
    ) => void;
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
    const { t } = useTranslation();
    const hasActiveFilters =
        filters.projects.length > 0 ||
        (canFilterByRole && filters.roles.length > 0) ||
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
                    heading: t('dashboard.people.active'),
                    options: personOptions.active.map(toComboboxOption),
                },
                {
                    heading: t('dashboard.people.deactivated'),
                    options: personOptions.deactivated.map(toComboboxOption),
                },
            ].filter((group) => group.options.length > 0),
        [personOptions, t],
    );

    return (
        <Card>
            <CardContent className="flex flex-col items-stretch gap-4 @min-[640px]:flex-row @min-[640px]:items-start @min-[640px]:justify-between">
                <div className="grid grid-cols-1 gap-4 @min-[480px]:grid-cols-2 @min-[640px]:flex @min-[640px]:flex-row @min-[640px]:flex-wrap @min-[640px]:items-center">
                    <MultiCombobox
                        label={t('dashboard.filters.project')}
                        allLabel={t('dashboard.filters.allProjects')}
                        value={filters.projects}
                        groups={[
                            {
                                heading: t('dashboard.filters.projects'),
                                options: projectOptions,
                            },
                        ]}
                        onChange={(values) =>
                            onFilterChange('projects', values)
                        }
                        size="sm"
                        className="@min-[640px]:w-48"
                    />

                    {canFilterByRole && (
                        <MultiCombobox
                            label={t('dashboard.filters.role')}
                            allLabel={t('dashboard.filters.allRoles')}
                            value={filters.roles}
                            groups={[
                                {
                                    heading: t('dashboard.filters.roles'),
                                    options: roleOptions,
                                },
                            ]}
                            onChange={(values) =>
                                onFilterChange('roles', values)
                            }
                            size="sm"
                            className="@min-[640px]:w-48"
                        />
                    )}

                    {canFilterByPerson && (
                        <Combobox
                            label={t('dashboard.filters.member')}
                            allLabel={t('dashboard.filters.allMembers')}
                            value={filters.person}
                            groups={personGroups}
                            onChange={(value) =>
                                onFilterChange('person', value)
                            }
                            size="sm"
                            className="w-full @min-[640px]:w-48"
                        />
                    )}

                    {hasActiveFilters && (
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={onClearFilters}
                        >
                            {t('dashboard.filters.clear')}
                        </Button>
                    )}
                </div>

                <Badge
                    className="rounded-md text-sm font-normal text-muted-foreground"
                    variant="neutral"
                >
                    {daysLabel}
                </Badge>
            </CardContent>
        </Card>
    );
}
