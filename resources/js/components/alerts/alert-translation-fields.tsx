import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { MESSAGE_MAX } from '@/lib/alerts';
import type {
    AlertDraft,
    AlertTranslationLanguage,
    AlertTranslations,
} from '@/types/alerts';

const NAME_MAX = 120;

const LANGUAGES: { value: AlertTranslationLanguage; label: string }[] = [
    { value: 'pt', label: 'Português' },
    { value: 'es', label: 'Español' },
];

type Props = {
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
    nameTranslations,
    messageTranslations,
    defaultMessages,
    variables,
    errors,
    onChange,
}: Props) {
    const change = (
        field: 'name_translations' | 'message_translations',
        language: AlertTranslationLanguage,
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

    return (
        <div className="flex flex-col gap-6">
            {LANGUAGES.map(({ value, label }) => {
                const nameError = errors[`name_translations.${value}`];
                const messageError = errors[`message_translations.${value}`];

                return (
                    <fieldset key={value} className="grid gap-3">
                        <legend className="mb-1 text-sm/5 font-semibold text-foreground">
                            {label}
                        </legend>
                        <div className="grid gap-2">
                            <Label htmlFor={`alert-name-${value}`}>
                                {`Alert name (${label})`}
                            </Label>
                            <Input
                                id={`alert-name-${value}`}
                                type="text"
                                maxLength={NAME_MAX}
                                value={nameTranslations[value]}
                                onChange={(event) =>
                                    change(
                                        'name_translations',
                                        value,
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(nameError)}
                            />
                            <InputError message={nameError} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor={`alert-message-${value}`}>
                                {`Message (${label})`}
                            </Label>
                            <Textarea
                                id={`alert-message-${value}`}
                                value={messageTranslations[value]}
                                maxLength={MESSAGE_MAX}
                                onChange={(event) =>
                                    change(
                                        'message_translations',
                                        value,
                                        event.target.value,
                                    )
                                }
                                className="h-20 resize-none"
                                aria-invalid={Boolean(messageError)}
                            />
                            <InputError message={messageError} />
                            <div className="flex flex-wrap items-center gap-2">
                                <Button
                                    type="button"
                                    variant="outline-neutral"
                                    size="xs"
                                    onClick={() =>
                                        change(
                                            'message_translations',
                                            value,
                                            defaultMessages[value],
                                        )
                                    }
                                >
                                    {`Use ${label} default`}
                                </Button>
                                <span className="text-[13px]/[18px] font-medium text-muted-foreground">
                                    {`Variables: ${variables.join(' ')}`}
                                </span>
                            </div>
                        </div>
                    </fieldset>
                );
            })}
        </div>
    );
}
