import { useTranslation } from 'react-i18next';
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

const AUDIENCES: {
    value: AlertAudienceValue;
    labelKey: string;
}[] = [
    { value: 'everyone', labelKey: 'alerts.appliesTo.everyone' },
    { value: 'teams', labelKey: 'alerts.appliesTo.teams' },
    { value: 'people', labelKey: 'alerts.appliesTo.people' },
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
    const { t } = useTranslation();
    const projectGroups: ComboboxGroup[] = [
        {
            heading: t('alerts.appliesTo.activeProjects'),
            options: options.projects,
        },
        ...(archivedProjects.length > 0
            ? [
                  {
                      heading: t('alerts.appliesTo.archivedProjects'),
                      options: archivedProjects.map((project) => ({
                          ...project,
                          label: t('alerts.appliesTo.archivedProject', {
                              name: project.label,
                          }),
                      })),
                  },
              ]
            : []),
    ];

    return (
        <div className="grid gap-4">
            <IdsSelect
                label={t('alerts.appliesTo.projects')}
                placeholder={t('alerts.appliesTo.allActiveProjects')}
                groups={projectGroups}
                ids={draft.project_ids}
                onChange={(project_ids) => onChange({ project_ids })}
            />

            <div className="grid gap-2">
                <Label id="alert-audience-label">
                    {t('alerts.appliesTo.people')}
                </Label>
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
                                {t(audience.labelKey)}
                            </TabsTrigger>
                        ))}
                    </TabsList>
                </Tabs>
            </div>

            {draft.audience === 'teams' && (
                <IdsSelect
                    label={t('alerts.appliesTo.teams')}
                    placeholder={t('alerts.appliesTo.chooseTeams')}
                    groups={[
                        {
                            heading: t('alerts.appliesTo.teams'),
                            options: options.roles,
                        },
                    ]}
                    ids={draft.role_ids}
                    error={errors.role_ids}
                    onChange={(role_ids) => onChange({ role_ids })}
                />
            )}

            {draft.audience === 'people' && (
                <IdsSelect
                    label={t('alerts.appliesTo.members')}
                    placeholder={t('alerts.appliesTo.chooseMembers')}
                    groups={[
                        {
                            heading: t('alerts.appliesTo.members'),
                            options: options.members,
                        },
                    ]}
                    ids={draft.member_ids}
                    error={errors.member_ids}
                    onChange={(member_ids) => onChange({ member_ids })}
                />
            )}
        </div>
    );
}
