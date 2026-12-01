import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { SyntheticEvent } from 'react';
import { useTranslation } from 'react-i18next';
import AlertAppliesToFields from '@/components/alerts/alert-applies-to-fields';
import AlertContentTabs, {
    tabWithError,
} from '@/components/alerts/alert-content-tabs';
import AlertFormSection from '@/components/alerts/alert-form-section';
import AlertNotifyFields from '@/components/alerts/alert-notify-fields';
import AlertTriggerFields from '@/components/alerts/alert-trigger-fields';
import AlertTypeField from '@/components/alerts/alert-type-field';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetBody,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { useAlertSummary } from '@/hooks/use-alert-summary';
import { messageAfterTypeChange } from '@/lib/alerts';
import { store, update as updateRoute } from '@/routes/alerts';
import type {
    AlertDraft,
    AlertEditor,
    AlertFormOptions,
    AlertTypeValue,
} from '@/types/alerts';

type Props = {
    readonly organization: string;
    readonly editor: AlertEditor;
    readonly formOptions: AlertFormOptions;
    readonly listQuery: Record<string, string>;
    readonly onClose: () => void;
};

/** Teams or members removed since the alert was saved are no longer offered, so they drop out of the draft. */
function withoutRemovedChoices(
    alert: AlertDraft,
    formOptions: AlertFormOptions,
): AlertDraft {
    const offered = (options: { value: string }[]) =>
        new Set(options.map((option) => Number(option.value)));
    const roles = offered(formOptions.roles);
    const members = offered(formOptions.members);

    return {
        ...alert,
        role_ids: alert.role_ids.filter((id) => roles.has(id)),
        member_ids: alert.member_ids.filter((id) => members.has(id)),
    };
}

/** Fields whose errors a change resolves: the field itself, plus the ones a new type or audience hides. */
const ERRORS_CLEARED_BY: Partial<Record<keyof AlertDraft, string[]>> = {
    type: ['thresholds', 'every_hours', 'idle_percent', 'idle_after_hours'],
    audience: ['role_ids', 'member_ids'],
    name_translations: ['name_translations.pt', 'name_translations.es'],
    message_translations: [
        'message_translations.pt',
        'message_translations.es',
    ],
};

function withoutFixedErrors(
    errors: Record<string, string>,
    patch: Partial<AlertDraft>,
): Record<string, string> {
    const fixed = new Set(
        (Object.keys(patch) as (keyof AlertDraft)[]).flatMap((field) => [
            field,
            ...(ERRORS_CLEARED_BY[field] ?? []),
        ]),
    );

    return Object.fromEntries(
        Object.entries(errors).filter(([field]) => !fixed.has(field)),
    );
}

/** Errors on array items (`thresholds.0`) are shown once, under the field itself. */
function fieldErrors(errors: Record<string, string>): Record<string, string> {
    return Object.entries(errors).reduce<Record<string, string>>(
        (fields, [key, message]) => {
            const field = key.replace(/\.\d+$/, '');

            return field in fields ? fields : { ...fields, [field]: message };
        },
        {},
    );
}

export default function AlertSheet({
    organization,
    editor,
    formOptions,
    listQuery,
    onClose,
}: Props) {
    const { t } = useTranslation();
    const isEditing = editor.mode === 'edit';
    const [draft, setDraft] = useState<AlertDraft>(() =>
        withoutRemovedChoices(editor.alert, formOptions),
    );
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const [contentTab, setContentTab] = useState('en');
    const summary = useAlertSummary(organization, draft, editor.summary);

    const type =
        formOptions.types.find((option) => option.value === draft.type) ??
        formOptions.types[0];

    const update = (patch: Partial<AlertDraft>) => {
        setDraft((current) => ({ ...current, ...patch }));
        setErrors((current) => withoutFixedErrors(current, patch));
    };

    const changeType = (next: AlertTypeValue) => {
        const nextType = formOptions.types.find(
            (option) => option.value === next,
        );

        if (!nextType) {
            update({ type: next });

            return;
        }

        update({
            type: next,
            message: messageAfterTypeChange(
                draft.message,
                type.defaultMessage,
                nextType.defaultMessage,
            ),
            message_translations: {
                pt: messageAfterTypeChange(
                    draft.message_translations.pt,
                    type.defaultMessages.pt,
                    nextType.defaultMessages.pt,
                ),
                es: messageAfterTypeChange(
                    draft.message_translations.es,
                    type.defaultMessages.es,
                    nextType.defaultMessages.es,
                ),
            },
        });
    };

    const handleOpenChange = (open: boolean) => {
        if (!open && !processing) {
            onClose();
        }
    };

    const submit = (event: SyntheticEvent<HTMLFormElement>) => {
        event.preventDefault();
        setProcessing(true);

        const options = {
            onError: (formErrors: Record<string, string>) => {
                const shown = fieldErrors(formErrors);

                setErrors(shown);
                setContentTab((current) => tabWithError(shown) ?? current);
            },
            onFinish: () => setProcessing(false),
        };

        if (editor.alert.id === null) {
            router.post(store.url({ organization }), draft, {
                ...options,
                // A new alert resets the list filters, so the page restarts from the new props. On a
                // validation error the sheet keeps the admin's draft.
                preserveState: 'errors',
            });

            return;
        }

        router.put(
            updateRoute.url(
                { organization, alert: editor.alert.id },
                { query: listQuery },
            ),
            draft,
            { ...options, preserveState: true, preserveScroll: true },
        );
    };

    return (
        <Sheet open onOpenChange={handleOpenChange}>
            <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-120">
                <SheetHeader className="p-6">
                    <SheetTitle>
                        {isEditing ? t('Edit alert') : t('New alert')}
                    </SheetTitle>
                    <SheetDescription>
                        {isEditing
                            ? t('Changes apply to the next notification sent.')
                            : t(
                                  'Remind people with a message of your own when something on their time needs attention.',
                              )}
                    </SheetDescription>
                </SheetHeader>

                <form
                    onSubmit={submit}
                    noValidate
                    className="flex min-h-0 flex-1 flex-col"
                >
                    <SheetBody className="gap-8">
                        <AlertFormSection title={t('Alert')}>
                            <AlertTypeField
                                value={draft.type}
                                options={formOptions.types}
                                onChange={changeType}
                            />
                        </AlertFormSection>

                        <AlertFormSection
                            title={t('Trigger')}
                            description={type.description}
                        >
                            <AlertTriggerFields
                                draft={draft}
                                triggers={formOptions.triggers}
                                errors={errors}
                                onChange={update}
                            />
                        </AlertFormSection>

                        <AlertFormSection title={t('Applies to')}>
                            <AlertAppliesToFields
                                draft={draft}
                                options={formOptions}
                                archivedProjects={editor.archivedProjects}
                                errors={errors}
                                onChange={update}
                            />
                        </AlertFormSection>

                        <AlertFormSection
                            title={t('Message')}
                            description={t(
                                'Starts from a default for the type. Variables fill in when it is sent. Português and Español are optional: anyone using a language left empty gets the English text.',
                            )}
                        >
                            <AlertContentTabs
                                draft={draft}
                                type={type}
                                summary={summary}
                                errors={errors}
                                tab={contentTab}
                                onTabChange={setContentTab}
                                onChange={update}
                            />
                        </AlertFormSection>

                        <AlertFormSection title={t('Notify')}>
                            <AlertNotifyFields
                                value={draft.recipients}
                                options={formOptions.recipients}
                                error={errors.recipients}
                                onChange={(recipients) =>
                                    update({ recipients })
                                }
                            />
                        </AlertFormSection>
                    </SheetBody>

                    <SheetFooter>
                        <p
                            aria-live="polite"
                            className="me-auto text-[13px]/[18px] font-medium text-muted-foreground"
                        >
                            {t('Reaches {{count}} people', {
                                count: summary.reach,
                            })}
                        </p>
                        <Button
                            type="button"
                            variant="outline-neutral"
                            onClick={() => handleOpenChange(false)}
                        >
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            {isEditing ? t('Save changes') : t('Create alert')}
                        </Button>
                    </SheetFooter>
                </form>
            </SheetContent>
        </Sheet>
    );
}
