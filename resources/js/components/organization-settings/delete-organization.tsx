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
                    {t('Delete this organization')}
                </p>
                <p className="text-sm text-slate-600 dark:text-slate-300">
                    {t(
                        "Permanently removes members, projects, tasks, tracked hours and screenshots. This can't be undone.",
                    )}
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
                        {t('Delete organization')}
                    </Button>
                </AlertDialogTrigger>

                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle className="wrap-anywhere">
                            {t('Delete {{name}}?', {
                                name: organization.name,
                            })}
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {t(
                                'This action is permanent and cannot be undone. The following will be removed:',
                            )}
                        </AlertDialogDescription>
                    </AlertDialogHeader>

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

                    <AlertDialogFooter>
                        <AlertDialogCancel>{t('Cancel')}</AlertDialogCancel>
                        <AlertDialogAction
                            variant="danger"
                            data-test="confirm-delete-organization-button"
                            onClick={(event) => {
                                event.preventDefault();
                                submit();
                            }}
                        >
                            {processing && <Spinner />}
                            {t('Delete organization')}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}
