import InputError from '@/components/input-error';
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
    readonly errors: Partial<Record<string, string>>;
    readonly onChange: (patch: Partial<AlertDraft>) => void;
};

function IdsSelect({
    label,
    placeholder,
    heading,
    ids,
    options,
    error,
    onChange,
}: {
    readonly label: string;
    readonly placeholder: string;
    readonly heading: string;
    readonly ids: number[];
    readonly options: AlertFormOption[];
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
                groups={[{ heading, options }]}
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
    errors,
    onChange,
}: Props) {
    const offeredProjectIds = new Set(
        options.projects.map((project) => Number(project.value)),
    );
    const visibleProjectIds = draft.project_ids.filter((id) =>
        offeredProjectIds.has(id),
    );
    const hiddenProjectIds = draft.project_ids.filter(
        (id) => !offeredProjectIds.has(id),
    );

    return (
        <div className="grid gap-4">
            <IdsSelect
                label="Projects"
                placeholder="All active projects"
                heading="Active projects"
                ids={visibleProjectIds}
                options={options.projects}
                onChange={(ids) =>
                    onChange({ project_ids: [...hiddenProjectIds, ...ids] })
                }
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
                    heading="Teams"
                    ids={draft.role_ids}
                    options={options.roles}
                    error={errors.role_ids}
                    onChange={(role_ids) => onChange({ role_ids })}
                />
            )}

            {draft.audience === 'people' && (
                <IdsSelect
                    label="Members"
                    placeholder="Choose members"
                    heading="Members"
                    ids={draft.member_ids}
                    options={options.members}
                    error={errors.member_ids}
                    onChange={(member_ids) => onChange({ member_ids })}
                />
            )}
        </div>
    );
}
