import { useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { Trans, useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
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
                    {t('orgSettings.deleteOrganization.title')}
                </p>
                <p className="text-sm text-slate-600 dark:text-slate-300">
                    {t('orgSettings.deleteOrganization.description')}
                </p>
            </div>

            <AlertDialog open={open} onOpenChange={handleOpenChange}>
                <AlertDialogTrigger asChild>
                    <Button
                        type="button"
                        variant="danger"
                        data-test="delete-organization-button"
                    >
                        <Trash2 />
                        {t('orgSettings.deleteOrganization.button')}
                    </Button>
                </AlertDialogTrigger>

                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle className="wrap-anywhere">
                            {t('orgSettings.deleteOrganization.dialogTitle', {
                                name: organization.name,
                            })}
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {t(
                                'orgSettings.deleteOrganization.dialogDescription',
                            )}
                        </AlertDialogDescription>
                    </AlertDialogHeader>

                    <ul className="list-disc space-y-1 pl-5 text-sm text-muted-foreground">
                        <li>
                            {t('orgSettings.deleteOrganization.items.members')}
                        </li>
                        <li>
                            {t('orgSettings.deleteOrganization.items.projects')}
                        </li>
                        <li>
                            {t('orgSettings.deleteOrganization.items.tasks')}
                        </li>
                        <li>
                            {t(
                                'orgSettings.deleteOrganization.items.trackedTime',
                            )}
                        </li>
                        <li>
                            {t(
                                'orgSettings.deleteOrganization.items.screenshots',
                            )}
                        </li>
                    </ul>

                    <p className="text-sm wrap-anywhere text-muted-foreground">
                        <Trans
                            i18nKey="orgSettings.deleteOrganization.confirmName"
                            values={{ name: organization.name }}
                            components={{ strong: <strong /> }}
                        />
                    </p>

                    <div className="grid gap-2">
                        <Label htmlFor="name" className="sr-only">
                            {t('orgSettings.deleteOrganization.nameLabel')}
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

                    <AlertDialogFooter>
                        <AlertDialogCancel>
                            {t('common.cancel')}
                        </AlertDialogCancel>
                        <AlertDialogAction
                            variant="danger"
                            data-test="confirm-delete-organization-button"
                            onClick={(event) => {
                                event.preventDefault();
                                submit();
                            }}
                        >
                            {processing && <Spinner />}
                            {t('orgSettings.deleteOrganization.button')}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}
