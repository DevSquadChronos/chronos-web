import InputError from '@/components/input-error';
import type { ComboboxGroup } from '@/components/ui/combobox';
import { Label } from '@/components/ui/label';
import { MultiCombobox } from '@/components/ui/multi-combobox';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import {
    SEGMENTED_LIST_CLASSES,
    SEGMENTED_TRIGGER_CLASSES,
} from '@/lib/dashboard';
import type {
    AlertAudienceValue,
    AlertDraft,
    AlertFormOption,
    AlertFormOptions,
} from '@/types/alerts';

const AUDIENCES: { value: AlertAudienceValue; label: string }[] = [
    { value: 'everyone', label: 'Everyone' },
    { value: 'teams', label: 'Teams' },
    { value: 'people', label: 'People' },
];

type Props = {
    readonly draft: AlertDraft;
    readonly options: Pick<AlertFormOptions, 'projects' | 'roles' | 'members'>;
    readonly archivedProjects: AlertFormOption[];
    readonly errors: Partial<Record<string, string>>;
    readonly onChange: (patch: Partial<AlertDraft>) => void;
};

function IdsSelect({
    label,
    placeholder,
    groups,
    ids,
    error,
    onChange,
}: {
    readonly label: string;
    readonly placeholder: string;
    readonly groups: ComboboxGroup[];
    readonly ids: number[];
    readonly error?: string;
    readonly onChange: (ids: number[]) => void;
}) {
    return (
        <div className="grid gap-2">
            <Label>{label}</Label>
            <MultiCombobox
                label={label}
                allLabel={placeholder}
                value={ids.map(String)}
                groups={groups}
                onChange={(values) => onChange(values.map(Number))}
                className="w-full sm:w-full"
            />
            <InputError message={error} />
        </div>
    );
}

export default function AlertAppliesToFields({
    draft,
    options,
    archivedProjects,
    errors,
    onChange,
}: Props) {
    const projectGroups: ComboboxGroup[] = [
        { heading: 'Active projects', options: options.projects },
        ...(archivedProjects.length > 0
            ? [
                  {
                      heading: 'Archived projects',
                      options: archivedProjects.map((project) => ({
                          ...project,
                          label: `${project.label} (archived)`,
                      })),
                  },
              ]
            : []),
    ];

    return (
        <div className="grid gap-4">
            <IdsSelect
                label="Projects"
                placeholder="All active projects"
                groups={projectGroups}
                ids={draft.project_ids}
                onChange={(project_ids) => onChange({ project_ids })}
            />

            <div className="grid gap-2">
                <Label id="alert-audience-label">People</Label>
                <Tabs
                    value={draft.audience}
                    onValueChange={(value) =>
                        onChange({ audience: value as AlertAudienceValue })
                    }
                >
                    <TabsList
                        aria-labelledby="alert-audience-label"
                        className={SEGMENTED_LIST_CLASSES}
                    >
                        {AUDIENCES.map((audience) => (
                            <TabsTrigger
                                key={audience.value}
                                value={audience.value}
                                className={SEGMENTED_TRIGGER_CLASSES}
                            >
                                {audience.label}
                            </TabsTrigger>
                        ))}
                    </TabsList>
                </Tabs>
            </div>

            {draft.audience === 'teams' && (
                <IdsSelect
                    label="Teams"
                    placeholder="Choose teams"
                    groups={[{ heading: 'Teams', options: options.roles }]}
                    ids={draft.role_ids}
                    error={errors.role_ids}
                    onChange={(role_ids) => onChange({ role_ids })}
                />
            )}

            {draft.audience === 'people' && (
                <IdsSelect
                    label="Members"
                    placeholder="Choose members"
                    groups={[{ heading: 'Members', options: options.members }]}
                    ids={draft.member_ids}
                    error={errors.member_ids}
                    onChange={(member_ids) => onChange({ member_ids })}
                />
            )}
        </div>
    );
}
