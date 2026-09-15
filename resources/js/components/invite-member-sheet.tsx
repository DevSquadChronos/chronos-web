import { Form } from '@inertiajs/react';
import { Pencil, Plus, ShieldCheck, X } from 'lucide-react';
import { Fragment, useState } from 'react';
import type { ChangeEvent, ClipboardEvent, KeyboardEvent } from 'react';
import CustomRoleSheet from '@/components/custom-role-sheet';
import InputError from '@/components/input-error';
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
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/invitations';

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
    const [emailChips, setEmailChips] = useState<string[]>([]);
    const [draftEmail, setDraftEmail] = useState('');
    const [emailError, setEmailError] = useState<string | null>(null);
    const [selectedRole, setSelectedRole] = useState<string>('');
    const [customPermissionKeys, setCustomPermissionKeys] = useState<string[]>(
        [],
    );
    const [customRoleDialogOpen, setCustomRoleDialogOpen] = useState(false);

    function reset() {
        setEmailChips([]);
        setDraftEmail('');
        setEmailError(null);
        setSelectedRole('');
        setCustomPermissionKeys([]);
        setCustomRoleDialogOpen(false);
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
            setEmailError(`"${value}" is not a valid email address.`);

            return false;
        }

        if (
            emailChips.some(
                (email) => email.toLowerCase() === value.toLowerCase(),
            )
        ) {
            setEmailError(`${value} has already been added.`);

            return false;
        }

        setEmailChips((chips) => [...chips, value]);
        setEmailError(null);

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
                    <SheetTitle>Invite members</SheetTitle>
                    <SheetDescription>
                        Invite one or more people by email. They'll all get the
                        access you choose below.
                    </SheetDescription>
                </SheetHeader>

                <Form
                    {...store.form({ organization: organization.slug })}
                    resetOnSuccess
                    disableWhileProcessing
                    onSuccess={() => {
                        handleOpenChange(false);
                    }}
                    className="flex flex-1 flex-col"
                >
                    {({ processing, errors, clearErrors }) => (
                        <>
                            <div className="flex flex-1 flex-col gap-6 overflow-y-auto p-6">
                                <div className="grid gap-2">
                                    <Label htmlFor="email_chip_input">
                                        Email addresses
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
                                            Add
                                        </Button>
                                    </div>
                                    <InputError
                                        message={emailError ?? undefined}
                                    />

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
                                                                Remove {email}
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
                                                {email}: {message}
                                            </p>
                                        );
                                    })}

                                    <InputError message={errors.emails} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="role">Role</Label>
                                    <Select
                                        name="role"
                                        required
                                        value={selectedRole}
                                        onValueChange={(value) => {
                                            setSelectedRole(value);

                                            if (value === 'custom') {
                                                setCustomRoleDialogOpen(true);
                                            } else {
                                                setCustomPermissionKeys([]);
                                            }
                                        }}
                                    >
                                        <SelectTrigger
                                            id="role"
                                            className="w-full"
                                            aria-invalid={!!errors.role}
                                        >
                                            <SelectValue placeholder="Select a role…" />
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
                                                    Custom role…
                                                </SelectItem>
                                            )}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.role} />
                                </div>

                                {selectedRole === 'custom' && (
                                    <div className="grid gap-2">
                                        <div className="flex items-center justify-between gap-3 rounded-lg border bg-muted/30 p-3">
                                            <div className="flex items-center gap-3">
                                                <div className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                                                    <ShieldCheck className="size-4" />
                                                </div>
                                                <div>
                                                    {customPermissionKeys.length >
                                                    0 ? (
                                                        <p className="text-sm font-medium">
                                                            {
                                                                customPermissionKeys.length
                                                            }{' '}
                                                            permission
                                                            {customPermissionKeys.length ===
                                                            1
                                                                ? ''
                                                                : 's'}{' '}
                                                            selected
                                                        </p>
                                                    ) : (
                                                        <p className="text-sm text-muted-foreground">
                                                            No permissions
                                                            configured yet.
                                                        </p>
                                                    )}
                                                </div>
                                            </div>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    setCustomRoleDialogOpen(
                                                        true,
                                                    )
                                                }
                                            >
                                                {customPermissionKeys.length >
                                                0 ? (
                                                    <>
                                                        <Pencil />
                                                        Edit
                                                    </>
                                                ) : (
                                                    'Configure'
                                                )}
                                            </Button>
                                        </div>
                                        <InputError
                                            message={errors.permissions}
                                        />

                                        {customPermissionKeys.map((key) => (
                                            <input
                                                key={key}
                                                type="hidden"
                                                name="permissions[]"
                                                value={key}
                                            />
                                        ))}
                                    </div>
                                )}

                                <CustomRoleSheet
                                    open={customRoleDialogOpen}
                                    onOpenChange={setCustomRoleDialogOpen}
                                    permissions={permissions}
                                    permissionKeys={customPermissionKeys}
                                    onSave={(permissionKeys) => {
                                        setCustomPermissionKeys(permissionKeys);
                                    }}
                                />
                            </div>

                            <SheetFooter className="sm:justify-between">
                                <p className="hidden text-sm text-slate-500 sm:block dark:text-neutral-400">
                                    {emailChips.length} email
                                    {emailChips.length === 1 ? '' : 's'} added
                                </p>
                                <div className="flex gap-3">
                                    <Button
                                        type="button"
                                        variant="outline-neutral"
                                        onClick={() => handleOpenChange(false)}
                                    >
                                        Cancel
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={emailChips.length === 0}
                                    >
                                        {processing && <Spinner />}
                                        Send invitation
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
