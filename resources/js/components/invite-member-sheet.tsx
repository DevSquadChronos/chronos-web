import { Form, router } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import { Fragment, useState } from 'react';
import type { ChangeEvent, ClipboardEvent, KeyboardEvent } from 'react';
import { useTranslation } from 'react-i18next';
import CustomRoleSheet from '@/components/custom-role-sheet';
import InputError from '@/components/input-error';
import { localizePermissions } from '@/components/members/permission-copy';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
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
import { store } from '@/routes/invitations';
import { store as storeRole } from '@/routes/roles';

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const EMAIL_SPLIT_PATTERN = /[,;\s]+/;

type RoleOption = {
    value: string;
    label: string;
};

type Permission = {
    key: string;
    label: string;
    description: string;
};

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    organization: {
        slug: string;
    };
    roles: RoleOption[];
    permissions: Permission[];
    canCreateRole: boolean;
};

export default function InviteMemberSheet({
    open,
    onOpenChange,
    organization,
    roles,
    permissions,
    canCreateRole,
}: Props) {
    const { t } = useTranslation();
    const localizedPermissions = localizePermissions(permissions, (key) =>
        t(key),
    );
    const [emailChips, setEmailChips] = useState<string[]>([]);
    const [draftEmail, setDraftEmail] = useState('');
    const [emailError, setEmailError] = useState<string | null>(null);
    const [emailsError, setEmailsError] = useState<string | undefined>(
        undefined,
    );
    const [selectedRole, setSelectedRole] = useState<string>('');
    const [customRoleDialogOpen, setCustomRoleDialogOpen] = useState(false);
    const [creatingRole, setCreatingRole] = useState(false);
    const [createRoleErrors, setCreateRoleErrors] = useState<
        Partial<Record<string, string>>
    >({});

    function reset() {
        setEmailChips([]);
        setDraftEmail('');
        setEmailError(null);
        setEmailsError(undefined);
        setSelectedRole('');
        setCustomRoleDialogOpen(false);
        setCreateRoleErrors({});
    }

    function createRole(permissionKeys: string[], name?: string) {
        setCreatingRole(true);

        router.post(
            storeRole.url({ organization: organization.slug }),
            { name, permissions: permissionKeys },
            {
                preserveState: true,
                preserveScroll: true,
                onSuccess: (page) => {
                    const created = (
                        page.props.invitableRoles as RoleOption[]
                    ).find((role) => role.label === name?.trim());

                    if (created) {
                        setSelectedRole(created.value);
                    }

                    setCreateRoleErrors({});
                    setCustomRoleDialogOpen(false);
                },
                onError: setCreateRoleErrors,
                onFinish: () => setCreatingRole(false),
            },
        );
    }

    function handleOpenChange(next: boolean) {
        if (!next) {
            reset();
        }

        onOpenChange(next);
    }

    function commitEmail(rawValue: string): boolean {
        const value = rawValue.trim();

        if (!value) {
            return false;
        }

        if (!EMAIL_PATTERN.test(value)) {
            setEmailError(t('members.invite.invalidEmail', { email: value }));

            return false;
        }

        if (
            emailChips.some(
                (email) => email.toLowerCase() === value.toLowerCase(),
            )
        ) {
            setEmailError(t('members.invite.alreadyAdded', { email: value }));

            return false;
        }

        setEmailChips((chips) => [...chips, value]);
        setEmailError(null);
        setEmailsError(undefined);

        return true;
    }

    function handleAddClick() {
        if (commitEmail(draftEmail)) {
            setDraftEmail('');
        }
    }

    function handleInputKeyDown(event: KeyboardEvent<HTMLInputElement>) {
        if (event.key === 'Enter' || event.key === ',') {
            event.preventDefault();

            if (commitEmail(draftEmail)) {
                setDraftEmail('');
            }
        }
    }

    function handleInputChange(event: ChangeEvent<HTMLInputElement>) {
        setDraftEmail(event.target.value);
        setEmailError(null);
    }

    function handlePaste(event: ClipboardEvent<HTMLInputElement>) {
        const tokens = event.clipboardData
            .getData('text')
            .split(EMAIL_SPLIT_PATTERN)
            .map((token) => token.trim())
            .filter(Boolean);

        if (tokens.length <= 1) {
            return;
        }

        event.preventDefault();
        tokens.forEach((token) => commitEmail(token));
        setDraftEmail('');
    }

    function removeEmailChip(email: string) {
        setEmailChips((chips) => chips.filter((chip) => chip !== email));
    }

    return (
        <Sheet open={open} onOpenChange={handleOpenChange}>
            <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-md">
                <SheetHeader className="p-6">
                    <SheetTitle>{t('members.invite.title')}</SheetTitle>
                    <SheetDescription>
                        {t('members.invite.description')}
                    </SheetDescription>
                </SheetHeader>

                <Form
                    {...store.form({ organization: organization.slug })}
                    resetOnSuccess
                    disableWhileProcessing
                    onSuccess={() => {
                        handleOpenChange(false);
                    }}
                    className="flex min-h-0 flex-1 flex-col"
                >
                    {({ processing, errors, clearErrors }) => (
                        <>
                            <SheetBody>
                                <div className="grid gap-2">
                                    <Label htmlFor="email_chip_input">
                                        {t('members.invite.emailAddresses')}
                                    </Label>
                                    <div className="flex">
                                        <Input
                                            id="email_chip_input"
                                            type="email"
                                            placeholder="email@example.com"
                                            value={draftEmail}
                                            onChange={handleInputChange}
                                            onKeyDown={handleInputKeyDown}
                                            onPaste={handlePaste}
                                            onBlur={() => {
                                                if (
                                                    !draftEmail.trim() &&
                                                    emailChips.length === 0
                                                ) {
                                                    setEmailsError(
                                                        t(
                                                            'members.invite.atLeastOne',
                                                        ),
                                                    );
                                                }
                                            }}
                                            aria-invalid={!!emailError}
                                            className="rounded-r-none focus-visible:z-10"
                                        />
                                        <Button
                                            type="button"
                                            variant="outline-neutral"
                                            className="btn-join-l -ml-px h-11 shrink-0 border-slate-300 focus-visible:z-10 dark:border-slate-600"
                                            onClick={handleAddClick}
                                        >
                                            <Plus />
                                            {t('common.add')}
                                        </Button>
                                    </div>
                                    <InputError
                                        message={emailError ?? undefined}
                                    />
                                    <InputError message={emailsError} />

                                    {emailChips.length > 0 && (
                                        <div className="flex flex-wrap gap-2">
                                            {emailChips.map((email) => (
                                                <Fragment key={email}>
                                                    <input
                                                        type="hidden"
                                                        name="emails[]"
                                                        value={email}
                                                    />
                                                    <Badge
                                                        variant="primary"
                                                        className="gap-1 py-1 pr-1.5 pl-2.5"
                                                    >
                                                        {email}
                                                        <button
                                                            type="button"
                                                            className="rounded-full p-0.5 hover:bg-primary/20"
                                                            onClick={() => {
                                                                removeEmailChip(
                                                                    email,
                                                                );
                                                                clearErrors(
                                                                    ...Object.keys(
                                                                        errors,
                                                                    ).filter(
                                                                        (key) =>
                                                                            key.startsWith(
                                                                                'emails.',
                                                                            ),
                                                                    ),
                                                                );
                                                            }}
                                                        >
                                                            <X className="size-3" />
                                                            <span className="sr-only">
                                                                {t(
                                                                    'members.invite.removeEmail',
                                                                    { email },
                                                                )}
                                                            </span>
                                                        </button>
                                                    </Badge>
                                                </Fragment>
                                            ))}
                                        </div>
                                    )}

                                    {emailChips.map((email, index) => {
                                        const message =
                                            errors[`emails.${index}`];

                                        if (!message) {
                                            return null;
                                        }

                                        return (
                                            <p
                                                key={email}
                                                className="text-sm text-destructive"
                                            >
                                                {t(
                                                    'members.invite.emailError',
                                                    {
                                                        email,
                                                        message,
                                                    },
                                                )}
                                            </p>
                                        );
                                    })}

                                    <InputError message={errors.emails} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="role">
                                        {t('common.role')}
                                    </Label>
                                    <Select
                                        name="role"
                                        required
                                        value={selectedRole}
                                        onValueChange={(value) => {
                                            if (value === 'custom') {
                                                setCreateRoleErrors({});
                                                setCustomRoleDialogOpen(true);

                                                return;
                                            }

                                            setSelectedRole(value);
                                        }}
                                    >
                                        <SelectTrigger
                                            id="role"
                                            className="w-full"
                                            aria-invalid={!!errors.role}
                                        >
                                            <SelectValue
                                                placeholder={t(
                                                    'members.roles.selectPlaceholder',
                                                )}
                                            />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {roles.map((role) => (
                                                <SelectItem
                                                    key={role.value}
                                                    value={role.value}
                                                >
                                                    {role.label}
                                                </SelectItem>
                                            ))}
                                            {canCreateRole && (
                                                <SelectItem value="custom">
                                                    {t('members.roles.custom')}
                                                </SelectItem>
                                            )}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.role} />
                                </div>

                                <CustomRoleSheet
                                    open={customRoleDialogOpen}
                                    onOpenChange={setCustomRoleDialogOpen}
                                    permissions={localizedPermissions}
                                    name=""
                                    permissionKeys={[]}
                                    errors={createRoleErrors}
                                    processing={creatingRole}
                                    onSave={createRole}
                                />
                            </SheetBody>

                            <SheetFooter className="sm:justify-between">
                                <p className="hidden text-sm text-slate-500 sm:block dark:text-slate-400">
                                    {t('members.invite.emailsAdded', {
                                        count: emailChips.length,
                                    })}
                                </p>
                                <div className="flex gap-3">
                                    <Button
                                        type="button"
                                        variant="outline-neutral"
                                        onClick={() => handleOpenChange(false)}
                                    >
                                        {t('common.cancel')}
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={emailChips.length === 0}
                                    >
                                        {processing && <Spinner />}
                                        {t('members.invite.sendInvitation')}
                                    </Button>
                                </div>
                            </SheetFooter>
                        </>
                    )}
                </Form>
            </SheetContent>
        </Sheet>
    );
}
