import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { hoursLabel } from '@/lib/alerts';
import { useFormat } from '@/lib/format';
import type { AlertDraft, AlertFormOptions } from '@/types/alerts';

type Props = {
    readonly draft: AlertDraft;
    readonly triggers: AlertFormOptions['triggers'];
    readonly errors: Partial<Record<string, string>>;
    readonly onChange: (patch: Partial<AlertDraft>) => void;
};

function Hint({ children }: { readonly children: string }) {
    return (
        <p className="text-[13px]/[18px] font-medium text-muted-foreground">
            {children}
        </p>
    );
}

function SelectField({
    id,
    label,
    hint,
    value,
    options,
    onChange,
}: {
    readonly id: string;
    readonly label: string;
    readonly hint: string;
    readonly value: string;
    readonly options: { value: string; label: string }[];
    readonly onChange: (value: string) => void;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <Select value={value} onValueChange={onChange}>
                <SelectTrigger id={id} className="w-full">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {options.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                            {option.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <Hint>{hint}</Hint>
        </div>
    );
}

export default function AlertTriggerFields({
    draft,
    triggers,
    errors,
    onChange,
}: Props) {
    const { t } = useTranslation();
    const { locale } = useFormat();

    if (draft.type === 'hourly') {
        return (
            <SelectField
                id="alert-every-hours"
                label={t('alerts.trigger.repeatEvery')}
                hint={t('alerts.trigger.repeatEveryHint')}
                value={draft.every_hours}
                options={triggers.everyHours.map((hours) => ({
                    value: hours,
                    label: triggers.qa.everyHours.includes(hours)
                        ? t('alerts.trigger.qaOnly', {
                              label: hoursLabel(hours, locale),
                          })
                        : hoursLabel(hours, locale),
                }))}
                onChange={(every_hours) => onChange({ every_hours })}
            />
        );
    }

    if (draft.type === 'estimate') {
        const toggleThreshold = (threshold: number, checked: boolean) =>
            onChange({
                thresholds: checked
                    ? [...draft.thresholds, threshold]
                    : draft.thresholds.filter((value) => value !== threshold),
            });

        return (
            <fieldset className="grid gap-2">
                <legend className="mb-2 text-sm font-medium text-foreground">
                    {t('alerts.trigger.notifyAt')}
                </legend>
                <div className="flex flex-wrap gap-x-5 gap-y-3">
                    {triggers.thresholds.map((threshold) => (
                        <Label
                            key={threshold}
                            className="flex cursor-pointer items-center gap-2 font-medium"
                        >
                            <Checkbox
                                checked={draft.thresholds.includes(threshold)}
                                onCheckedChange={(checked) =>
                                    toggleThreshold(threshold, checked === true)
                                }
                                aria-invalid={Boolean(errors.thresholds)}
                            />
                            {triggers.qa.thresholds.includes(threshold)
                                ? t('alerts.trigger.qaOnly', {
                                      label: `${threshold}%`,
                                  })
                                : `${threshold}%`}
                        </Label>
                    ))}
                </div>
                <Hint>{t('alerts.trigger.estimateHint')}</Hint>
                <InputError message={errors.thresholds} />
            </fieldset>
        );
    }

    return (
        <div className="grid gap-4">
            <SelectField
                id="alert-idle-percent"
                label={t('alerts.trigger.idleTimePasses')}
                hint={t('alerts.trigger.idleTimePassesHint')}
                value={String(draft.idle_percent)}
                options={triggers.idlePercents.map((percent) => ({
                    value: String(percent),
                    label: triggers.qa.idlePercents.includes(percent)
                        ? t('alerts.trigger.qaOnly', { label: `${percent}%` })
                        : `${percent}%`,
                }))}
                onChange={(value) => onChange({ idle_percent: Number(value) })}
            />
            <SelectField
                id="alert-idle-after-hours"
                label={t('alerts.trigger.startCheckingAfter')}
                hint={t('alerts.trigger.startCheckingAfterHint')}
                value={draft.idle_after_hours}
                options={triggers.idleAfterHours.map((hours) => ({
                    value: hours,
                    label: triggers.qa.idleAfterHours.includes(hours)
                        ? t('alerts.trigger.qaOnly', {
                              label: t('alerts.trigger.hoursTracked', {
                                  hours: hoursLabel(hours, locale),
                              }),
                          })
                        : t('alerts.trigger.hoursTracked', {
                              hours: hoursLabel(hours, locale),
                          }),
                }))}
                onChange={(idle_after_hours) => onChange({ idle_after_hours })}
            />
        </div>
    );
}
