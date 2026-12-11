import { useForm } from '@inertiajs/react';
import { UserRoundCog } from 'lucide-react';
import { useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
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
import { Combobox } from '@/components/ui/combobox';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { update } from '@/routes/organization/ownership';

export type TransferCandidate = {
    id: number;
    name: string;
    email: string;
    role: string;
};

type Props = {
    readonly organization: {
        name: string;
        slug: string;
    };
    readonly candidates: ReadonlyArray<TransferCandidate>;
    readonly hasPassword: boolean;
};

export default function TransferOwnership({
    organization,
    candidates,
    hasPassword,
}: Props) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const passwordInput = useRef<HTMLInputElement>(null);
    const { data, setData, put, processing, errors, reset, clearErrors } =
        useForm({ user_id: '', password: '' });

    function handleOpenChange(next: boolean) {
        setOpen(next);

        if (!next) {
            clearErrors();
            reset();
        }
    }

    function submit() {
        put(update.url({ organization: organization.slug }), {
            preserveScroll: true,
            onError: (formErrors) => {
                if (formErrors.password) {
                    passwordInput.current?.focus();
                }
            },
            onSuccess: () => setOpen(false),
        });
    }

    return (
        <div className="flex shrink-0 flex-col items-start gap-4 self-stretch sm:min-h-[100px] sm:flex-row sm:items-center sm:justify-between">
            <div className="space-y-0.5">
                <p className="text-sm font-medium">{t('Transfer ownership')}</p>
                <p className="text-sm text-slate-600 dark:text-slate-300">
                    {candidates.length > 0
                        ? t(
                              'Make another active member the owner of this organization. You will become an Admin.',
                          )
                        : t(
                              'Invite or reactivate a member to transfer ownership.',
                          )}
                </p>
            </div>

            {candidates.length > 0 && (
                <AlertDialog open={open} onOpenChange={handleOpenChange}>
                    <AlertDialogTrigger asChild>
                        <Button
                            type="button"
                            variant="danger"
                            data-test="transfer-ownership-button"
                        >
                            <UserRoundCog />
                            {t('Transfer ownership')}
                        </Button>
                    </AlertDialogTrigger>

                    <AlertDialogContent>
                        <AlertDialogHeader>
                            <AlertDialogTitle className="wrap-anywhere">
                                {t('Transfer ownership of {{name}}?', {
                                    name: organization.name,
                                })}
                            </AlertDialogTitle>
                            <AlertDialogDescription>
                                {t(
                                    'The selected member becomes the owner right away and you become an Admin. Only the new owner can transfer it back.',
                                )}
                            </AlertDialogDescription>
                        </AlertDialogHeader>

                        <div className="grid gap-2">
                            <Label htmlFor="user_id">{t('New owner')}</Label>
                            <Combobox
                                id="user_id"
                                label={t('New owner')}
                                placeholder={t('Select a member…')}
                                emptyText={t('No members found.')}
                                value={data.user_id || null}
                                groups={[
                                    {
                                        heading: t('Active members'),
                                        options: candidates.map(
                                            (candidate) => ({
                                                value: String(candidate.id),
                                                label: candidate.name,
                                                description: `${candidate.role} · ${candidate.email}`,
                                            }),
                                        ),
                                    },
                                ]}
                                onChange={(value) =>
                                    setData('user_id', value ?? '')
                                }
                                invalid={!!errors.user_id}
                                className="w-full"
                                contentClassName="w-(--radix-popover-trigger-width)"
                                modal
                            />
                            <InputError message={errors.user_id} />
                        </div>

                        {hasPassword && (
                            <div className="grid gap-2">
                                <Label htmlFor="transfer-password">
                                    {t('Your password')}
                                </Label>
                                <PasswordInput
                                    id="transfer-password"
                                    name="password"
                                    ref={passwordInput}
                                    value={data.password}
                                    onChange={(event) =>
                                        setData('password', event.target.value)
                                    }
                                    autoComplete="current-password"
                                    onKeyDown={(event) => {
                                        if (event.key === 'Enter') {
                                            event.preventDefault();
                                            submit();
                                        }
                                    }}
                                />
                                <InputError message={errors.password} />
                            </div>
                        )}

                        <AlertDialogFooter>
                            <AlertDialogCancel>{t('Cancel')}</AlertDialogCancel>
                            <AlertDialogAction
                                variant="danger"
                                data-test="confirm-transfer-ownership-button"
                                onClick={(event) => {
                                    event.preventDefault();
                                    submit();
                                }}
                            >
                                {processing && <Spinner />}
                                {t('Transfer ownership')}
                            </AlertDialogAction>
                        </AlertDialogFooter>
                    </AlertDialogContent>
                </AlertDialog>
            )}
        </div>
    );
}
