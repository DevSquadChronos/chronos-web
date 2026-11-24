import { useTranslation } from 'react-i18next';
import AlertMessageField from '@/components/alerts/alert-message-field';
import AlertNotificationPreview from '@/components/alerts/alert-notification-preview';
import AlertTranslationFields, {
    LANGUAGES,
} from '@/components/alerts/alert-translation-fields';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import type {
    AlertDraft,
    AlertFormOptions,
    AlertSummary,
} from '@/types/alerts';

type AlertTypeOption = AlertFormOptions['types'][number];

const ENGLISH = 'en';

type Props = {
    readonly draft: AlertDraft;
    readonly type: AlertTypeOption;
    readonly summary: AlertSummary;
    readonly errors: Record<string, string>;
    readonly tab: string;
    readonly onTabChange: (tab: string) => void;
    readonly onChange: (patch: Partial<AlertDraft>) => void;
};

/** The tab holding the first validation error, so a failed save lands where the fix is. */
export function tabWithError(errors: Record<string, string>): string | null {
    if (errors.name || errors.message) {
        return ENGLISH;
    }

    return (
        LANGUAGES.find(
            ({ value }) =>
                errors[`name_translations.${value}`] ||
                errors[`message_translations.${value}`],
        )?.value ?? null
    );
}

function ErrorDot() {
    const { t } = useTranslation();

    return (
        <>
            <span
                aria-hidden="true"
                className="size-1.5 rounded-full bg-destructive"
            />
            <span className="sr-only">{t('alerts.content.hasErrors')}</span>
        </>
    );
}

export default function AlertContentTabs({
    draft,
    type,
    summary,
    errors,
    tab,
    onTabChange,
    onChange,
}: Props) {
    const { t } = useTranslation();

    return (
        <Tabs value={tab} onValueChange={onTabChange}>
            <TabsList className="w-full overflow-x-visible">
                <TabsTrigger value={ENGLISH} className="min-w-0 px-2">
                    <span>{t('alerts.content.english')}</span>
                    <span className="text-xs font-normal">
                        {t('alerts.content.required')}
                    </span>
                    {(errors.name || errors.message) && <ErrorDot />}
                </TabsTrigger>
                {LANGUAGES.map(({ value, label }) => (
                    <TabsTrigger
                        key={value}
                        value={value}
                        className="min-w-0 px-2"
                    >
                        <span>{label}</span>
                        <span className="text-xs font-normal">
                            {t('alerts.content.optional')}
                        </span>
                        {(errors[`name_translations.${value}`] ||
                            errors[`message_translations.${value}`]) && (
                            <ErrorDot />
                        )}
                    </TabsTrigger>
                ))}
            </TabsList>

            <TabsContent
                value={ENGLISH}
                forceMount
                className="grid gap-4 data-[state=inactive]:hidden"
            >
                <div className="grid gap-2">
                    <Label htmlFor="alert-name">
                        {t('alerts.content.nameEnglish')}
                    </Label>
                    <Input
                        id="alert-name"
                        type="text"
                        required
                        maxLength={120}
                        value={draft.name}
                        onChange={(event) =>
                            onChange({ name: event.target.value })
                        }
                        placeholder={t('alerts.content.namePlaceholder')}
                        aria-invalid={Boolean(errors.name)}
                    />
                    <InputError message={errors.name} />
                </div>
                <AlertMessageField
                    value={draft.message}
                    variables={type.variables}
                    error={errors.message}
                    onChange={(message) => onChange({ message })}
                    onReset={() => onChange({ message: type.defaultMessage })}
                />
                <AlertNotificationPreview
                    title={draft.name.trim() || type.label}
                    message={draft.message}
                    summary={summary}
                />
            </TabsContent>

            {LANGUAGES.map(({ value, label }) => (
                <TabsContent
                    key={value}
                    value={value}
                    forceMount
                    className="grid gap-4 data-[state=inactive]:hidden"
                >
                    <AlertTranslationFields
                        language={value}
                        label={label}
                        nameTranslations={draft.name_translations}
                        messageTranslations={draft.message_translations}
                        defaultMessages={type.defaultMessages}
                        variables={type.variables}
                        errors={errors}
                        onChange={onChange}
                    />
                    <AlertNotificationPreview
                        title={
                            draft.name_translations[value].trim() ||
                            draft.name.trim() ||
                            type.label
                        }
                        message={
                            draft.message_translations[value].trim() ||
                            draft.message
                        }
                        summary={summary}
                    />
                </TabsContent>
            ))}
        </Tabs>
    );
}
