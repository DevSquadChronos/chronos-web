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
    { value: 'everyone', labelKey: 'Everyone' },
    { value: 'teams', labelKey: 'Teams' },
    { value: 'people', labelKey: 'People' },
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
            heading: t('Active projects'),
            options: options.projects,
        },
        ...(archivedProjects.length > 0
            ? [
                  {
                      heading: t('Archived projects'),
                      options: archivedProjects.map((project) => ({
                          ...project,
                          label: t('{{name}} (archived)', {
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
                label={t('Projects')}
                placeholder={t('All active projects')}
                groups={projectGroups}
                ids={draft.project_ids}
                onChange={(project_ids) => onChange({ project_ids })}
            />

            <div className="grid gap-2">
                <Label id="alert-audience-label">{t('People')}</Label>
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
                    label={t('Teams')}
                    placeholder={t('Choose teams')}
                    groups={[
                        {
                            heading: t('Teams'),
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
                    label={t('Members')}
                    placeholder={t('Choose members')}
                    groups={[
                        {
                            heading: t('Members'),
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
