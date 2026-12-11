import { useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import InputError from '@/components/input-error';
import type { TransferCandidate } from '@/components/organization-settings/transfer-ownership';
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

export type OwnershipTransfer = {
    organization: {
        id: number;
        name: string;
    };
    candidates: ReadonlyArray<TransferCandidate>;
};

type Props = {
    readonly hasPassword: boolean;
    readonly ownershipTransfers: ReadonlyArray<OwnershipTransfer>;
};

type DeleteUserForm = {
    password: string;
    new_owners: Record<string, string>;
};

export default function DeleteUser({ hasPassword, ownershipTransfers }: Props) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const passwordInput = useRef<HTMLInputElement>(null);
    const {
        data,
        setData,
        delete: destroy,
        processing,
        errors,
        reset,
        clearErrors,
    } = useForm<DeleteUserForm>({ password: '', new_owners: {} });
    const fieldErrors = errors as Record<string, string | undefined>;

    function handleOpenChange(next: boolean) {
        setOpen(next);

        if (!next) {
            clearErrors();
            reset();
        }
    }

    function chooseNewOwner(organizationId: number, userId: string | null) {
        setData('new_owners', {
            ...data.new_owners,
            [organizationId]: userId ?? '',
        });
    }

    function submit() {
        destroy(ProfileController.destroy.url(), {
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
                <p className="text-sm font-medium">
                    {t('Delete your account')}
                </p>
                <p className="text-sm text-slate-600 dark:text-slate-300">
                    {t(
                        "Permanently deletes your account, profile information, and access to every organization you belong to. This can't be undone.",
                    )}
                </p>
            </div>

            <AlertDialog open={open} onOpenChange={handleOpenChange}>
                <AlertDialogTrigger asChild>
                    <Button variant="danger" data-test="delete-user-button">
                        <Trash2 />
                        {t('Delete account')}
                    </Button>
                </AlertDialogTrigger>

                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            {t('Are you sure you want to delete your account?')}
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {hasPassword
                                ? t(
                                      'Once your account is deleted, all of its resources and data will also be permanently deleted. Please enter your password to confirm you would like to permanently delete your account.',
                                  )
                                : t(
                                      'Once your account is deleted, all of its resources and data will also be permanently deleted.',
                                  )}
                        </AlertDialogDescription>
                    </AlertDialogHeader>

                    {ownershipTransfers.length > 0 && (
                        <div className="grid gap-3 rounded-2xl border border-border bg-secondary p-4">
                            <p className="text-sm text-muted-foreground">
                                {t(
                                    "You own organizations that still have other members. Choose a new owner for each one. The member you choose becomes the organization's Owner, replacing their current role.",
                                )}
                            </p>

                            <div className="grid max-h-72 gap-4 overflow-y-auto pr-1">
                                {ownershipTransfers.map(
                                    ({ organization, candidates }) => {
                                        const fieldId = `new-owner-${organization.id}`;
                                        const error =
                                            fieldErrors[
                                                `new_owners.${organization.id}`
                                            ];

                                        return (
                                            <div
                                                key={organization.id}
                                                className="grid gap-2"
                                            >
                                                <Label
                                                    htmlFor={fieldId}
                                                    className="wrap-anywhere"
                                                >
                                                    {t(
                                                        'New owner of {{organization}}',
                                                        {
                                                            organization:
                                                                organization.name,
                                                        },
                                                    )}
                                                </Label>
                                                <Combobox
                                                    id={fieldId}
                                                    label={t(
                                                        'New owner of {{organization}}',
                                                        {
                                                            organization:
                                                                organization.name,
                                                        },
                                                    )}
                                                    placeholder={t(
                                                        'Select a member…',
                                                    )}
                                                    emptyText={t(
                                                        'No members found.',
                                                    )}
                                                    value={
                                                        data.new_owners[
                                                            organization.id
                                                        ] || null
                                                    }
                                                    groups={[
                                                        {
                                                            heading:
                                                                t(
                                                                    'Active members',
                                                                ),
                                                            options:
                                                                candidates.map(
                                                                    (
                                                                        candidate,
                                                                    ) => ({
                                                                        value: String(
                                                                            candidate.id,
                                                                        ),
                                                                        label: candidate.name,
                                                                        description: `${candidate.role} · ${candidate.email}`,
                                                                    }),
                                                                ),
                                                        },
                                                    ]}
                                                    onChange={(value) =>
                                                        chooseNewOwner(
                                                            organization.id,
                                                            value,
                                                        )
                                                    }
                                                    invalid={!!error}
                                                    className="w-full"
                                                    contentClassName="w-(--radix-popover-trigger-width)"
                                                    modal
                                                />
                                                <InputError message={error} />
                                            </div>
                                        );
                                    },
                                )}
                            </div>
                        </div>
                    )}

                    {hasPassword && (
                        <div className="grid gap-2">
                            <Label htmlFor="password" className="sr-only">
                                {t('Password')}{' '}
                            </Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                ref={passwordInput}
                                value={data.password}
                                onChange={(event) =>
                                    setData('password', event.target.value)
                                }
                                placeholder={t('Password')}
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
                            disabled={processing}
                            data-test="confirm-delete-user-button"
                            onClick={(event) => {
                                event.preventDefault();
                                submit();
                            }}
                        >
                            {processing && <Spinner />}
                            {t('Delete account')}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}
