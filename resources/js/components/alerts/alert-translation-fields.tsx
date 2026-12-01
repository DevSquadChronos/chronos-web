import { useTranslation } from 'react-i18next';
import AlertMessageField from '@/components/alerts/alert-message-field';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type {
    AlertDraft,
    AlertTranslationLanguage,
    AlertTranslations,
} from '@/types/alerts';

const NAME_MAX = 120;

/** Endonyms: each language is named in its own language, so these labels are not translated. */
export const LANGUAGES: { value: AlertTranslationLanguage; label: string }[] = [
    { value: 'pt', label: 'Português' },
    { value: 'es', label: 'Español' },
];

type Props = {
    readonly language: AlertTranslationLanguage;
    readonly label: string;
    readonly nameTranslations: AlertTranslations;
    readonly messageTranslations: AlertTranslations;
    readonly defaultMessages: AlertTranslations;
    readonly variables: string[];
    readonly errors: Record<string, string>;
    readonly onChange: (
        patch: Pick<AlertDraft, 'name_translations' | 'message_translations'>,
    ) => void;
};

export default function AlertTranslationFields({
    language,
    label,
    nameTranslations,
    messageTranslations,
    defaultMessages,
    variables,
    errors,
    onChange,
}: Props) {
    const { t } = useTranslation();
    const change = (
        field: 'name_translations' | 'message_translations',
        text: string,
    ) =>
        onChange({
            name_translations: nameTranslations,
            message_translations: messageTranslations,
            [field]: {
                ...(field === 'name_translations'
                    ? nameTranslations
                    : messageTranslations),
                [language]: text,
            },
        });

    const nameError = errors[`name_translations.${language}`];
    const messageError = errors[`message_translations.${language}`];

    return (
        <div className="grid gap-4">
            <p className="text-[13px]/[18px] font-medium text-muted-foreground">
                {t(
                    'Optional. Leave empty to send the English text to members using {{language}}.',
                    { language: label },
                )}
            </p>
            <div className="grid gap-2">
                <Label htmlFor={`alert-name-${language}`}>
                    {t('Alert name ({{language}})', { language: label })}
                </Label>
                <Input
                    id={`alert-name-${language}`}
                    type="text"
                    maxLength={NAME_MAX}
                    value={nameTranslations[language]}
                    onChange={(event) =>
                        change('name_translations', event.target.value)
                    }
                    aria-invalid={Boolean(nameError)}
                />
                <InputError message={nameError} />
            </div>
            <AlertMessageField
                id={`alert-message-${language}`}
                label={t('Message ({{language}})', {
                    language: label,
                })}
                value={messageTranslations[language]}
                variables={variables}
                error={messageError}
                onChange={(text) => change('message_translations', text)}
                onReset={() =>
                    change('message_translations', defaultMessages[language])
                }
            />
        </div>
    );
}
