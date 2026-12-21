import { useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { Trans, useTranslation } from 'react-i18next';
import ConfirmDialog from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { AlertDialogTrigger } from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { destroy } from '@/routes/organization';

type Props = {
    readonly organization: {
        name: string;
        slug: string;
    };
};

export default function DeleteOrganization({ organization }: Props) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const nameInput = useRef<HTMLInputElement>(null);
    const {
        data,
        setData,
        delete: destroyOrganization,
        processing,
        errors,
        reset,
        clearErrors,
    } = useForm({ name: '' });

    function handleOpenChange(next: boolean) {
        setOpen(next);

        if (!next) {
            clearErrors();
            reset('name');
        }
    }

    function submit() {
        destroyOrganization(destroy.url({ organization: organization.slug }), {
            preserveScroll: true,
            onError: () => nameInput.current?.focus(),
            onSuccess: () => setOpen(false),
        });
    }

    return (
        <div className="flex shrink-0 flex-col items-start gap-4 self-stretch sm:min-h-[100px] sm:flex-row sm:items-center sm:justify-between">
            <div className="space-y-0.5">
                <p className="text-sm font-medium">
                    {t('Delete this organization')}
                </p>
                <p className="text-sm text-slate-600 dark:text-slate-300">
                    {t(
                        "Permanently removes members, projects, tasks, tracked hours and screenshots. This can't be undone.",
                    )}
                </p>
            </div>

            <ConfirmDialog
                open={open}
                onOpenChange={handleOpenChange}
                trigger={
                    <AlertDialogTrigger asChild>
                        <Button
                            type="button"
                            variant="danger"
                            data-test="delete-organization-button"
                        >
                            <Trash2 />
                            {t('Delete organization')}
                        </Button>
                    </AlertDialogTrigger>
                }
                title={t('Delete {{name}}?', {
                    name: organization.name,
                })}
                titleClassName="wrap-anywhere"
                description={t(
                    'This action is permanent and cannot be undone. The following will be removed:',
                )}
                cancelLabel={t('Cancel')}
                confirmLabel={t('Delete organization')}
                variant="danger"
                processing={processing}
                confirmDisabled={false}
                confirmTestId="confirm-delete-organization-button"
                keepOpenOnConfirm
                onConfirm={submit}
            >
                <ul className="list-disc space-y-1 pl-5 text-sm text-muted-foreground">
                    <li>{t('Members')}</li>
                    <li>{t('Projects')}</li>
                    <li>{t('Tasks')}</li>
                    <li>{t('Tracked time')}</li>
                    <li>{t('Screenshots')}</li>
                </ul>

                <p className="text-sm wrap-anywhere text-muted-foreground">
                    <Trans
                        i18nKey="Type <strong>{{name}}</strong> to confirm."
                        values={{ name: organization.name }}
                        components={{ strong: <strong /> }}
                    />
                </p>

                <div className="grid gap-2">
                    <Label htmlFor="name" className="sr-only">
                        {t('Organization name')}
                    </Label>
                    <Input
                        id="name"
                        name="name"
                        ref={nameInput}
                        value={data.name}
                        onChange={(event) =>
                            setData('name', event.target.value)
                        }
                        autoComplete="off"
                        onKeyDown={(event) => {
                            if (event.key === 'Enter') {
                                event.preventDefault();
                                submit();
                            }
                        }}
                    />
                    <InputError message={errors.name} />
                </div>
            </ConfirmDialog>
        </div>
    );
}
