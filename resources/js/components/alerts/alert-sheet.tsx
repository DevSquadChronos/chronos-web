import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import AlertAppliesToFields from '@/components/alerts/alert-applies-to-fields';
import AlertFormSection from '@/components/alerts/alert-form-section';
import AlertMessageField from '@/components/alerts/alert-message-field';
import AlertNotificationPreview from '@/components/alerts/alert-notification-preview';
import AlertNotifyFields from '@/components/alerts/alert-notify-fields';
import AlertTranslationFields from '@/components/alerts/alert-translation-fields';
import AlertTriggerFields from '@/components/alerts/alert-trigger-fields';
import AlertTypeField from '@/components/alerts/alert-type-field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
    const isEditing = editor.mode === 'edit';
    const [draft, setDraft] = useState<AlertDraft>(() =>
        withoutRemovedChoices(editor.alert, formOptions),
    );
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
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

        update({
            type: next,
            message: nextType
                ? messageAfterTypeChange(
                      draft.message,
                      type.defaultMessage,
                      nextType.defaultMessage,
                  )
                : draft.message,
        });
    };

    const handleOpenChange = (open: boolean) => {
        if (!open && !processing) {
            onClose();
        }
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setProcessing(true);

        const options = {
            onError: (formErrors: Record<string, string>) =>
                setErrors(fieldErrors(formErrors)),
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
                        {isEditing ? 'Edit alert' : 'New alert'}
                    </SheetTitle>
                    <SheetDescription>
                        {isEditing
                            ? 'Changes apply to the next notification sent.'
                            : 'Remind people with a message of your own when something on their time needs attention.'}
                    </SheetDescription>
                </SheetHeader>

                <form
                    onSubmit={submit}
                    noValidate
                    className="flex min-h-0 flex-1 flex-col"
                >
                    <SheetBody className="gap-8">
                        <AlertFormSection title="Alert">
                            <div className="grid gap-2">
                                <Label htmlFor="alert-name">Alert name</Label>
                                <Input
                                    id="alert-name"
                                    type="text"
                                    required
                                    maxLength={120}
                                    value={draft.name}
                                    onChange={(event) =>
                                        update({ name: event.target.value })
                                    }
                                    placeholder="e.g. Hourly check-in"
                                    aria-invalid={Boolean(errors.name)}
                                />
                                <InputError message={errors.name} />
                            </div>
                            <AlertTypeField
                                value={draft.type}
                                options={formOptions.types}
                                onChange={changeType}
                            />
                        </AlertFormSection>

                        <AlertFormSection
                            title="Trigger"
                            description={type.description}
                        >
                            <AlertTriggerFields
                                draft={draft}
                                triggers={formOptions.triggers}
                                errors={errors}
                                onChange={update}
                            />
                        </AlertFormSection>

                        <AlertFormSection title="Applies to">
                            <AlertAppliesToFields
                                draft={draft}
                                options={formOptions}
                                archivedProjects={editor.archivedProjects}
                                errors={errors}
                                onChange={update}
                            />
                        </AlertFormSection>

                        <AlertFormSection
                            title="Message"
                            description="Starts from a default for the type. Variables fill in when it is sent."
                        >
                            <AlertMessageField
                                value={draft.message}
                                variables={type.variables}
                                error={errors.message}
                                onChange={(message) => update({ message })}
                                onReset={() =>
                                    update({ message: type.defaultMessage })
                                }
                            />
                            <AlertNotificationPreview
                                title={draft.name.trim() || type.label}
                                message={draft.message}
                                summary={summary}
                            />
                        </AlertFormSection>

                        <AlertFormSection
                            title="Other languages"
                            description="Optional. Members using the app in Português or Español get these. Anyone else, or a language left empty, gets the text above."
                        >
                            <AlertTranslationFields
                                nameTranslations={draft.name_translations}
                                messageTranslations={draft.message_translations}
                                defaultMessages={type.defaultMessages}
                                variables={type.variables}
                                errors={errors}
                                onChange={update}
                            />
                        </AlertFormSection>

                        <AlertFormSection title="Notify">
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
                            {`Reaches ${summary.reachLabel}`}
                        </p>
                        <Button
                            type="button"
                            variant="outline-neutral"
                            onClick={() => handleOpenChange(false)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            {isEditing ? 'Save changes' : 'Create alert'}
                        </Button>
                    </SheetFooter>
                </form>
            </SheetContent>
        </Sheet>
    );
}
