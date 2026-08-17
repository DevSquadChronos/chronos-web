import { Form } from '@inertiajs/react';
import { Pencil, Plus, ShieldCheck, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import CustomRoleDialog from '@/components/custom-role-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/invitations';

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

export default function InviteMemberDialog({
    open,
    onOpenChange,
    organization,
    roles,
    permissions,
    canCreateRole,
}: Props) {
    const [emailRows, setEmailRows] = useState<number[]>([0]);
    const [selectedRole, setSelectedRole] = useState<string>('');
    const [customRoleName, setCustomRoleName] = useState<string>('');
    const [customPermissionKeys, setCustomPermissionKeys] = useState<string[]>(
        [],
    );
    const [customRoleDialogOpen, setCustomRoleDialogOpen] = useState(false);
    const [customRoleDialogKey, setCustomRoleDialogKey] = useState(0);
    const emailListRef = useRef<HTMLDivElement>(null);
    const shouldScrollToBottom = useRef(false);

    function reset() {
        setEmailRows([0]);
        setSelectedRole('');
        setCustomRoleName('');
        setCustomPermissionKeys([]);
        setCustomRoleDialogOpen(false);
    }

    function openCustomRoleDialog() {
        setCustomRoleDialogOpen(true);
        setCustomRoleDialogKey((key) => key + 1);
    }

    function addEmailRow() {
        shouldScrollToBottom.current = true;
        setEmailRows((rows) => [
            ...rows,
            rows.length === 0 ? 0 : Math.max(...rows) + 1,
        ]);
    }

    useEffect(() => {
        if (shouldScrollToBottom.current && emailListRef.current) {
            emailListRef.current.scrollTop = emailListRef.current.scrollHeight;
            shouldScrollToBottom.current = false;
        }
    }, [emailRows]);

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    reset();
                }

                onOpenChange(next);
            }}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Invite member</DialogTitle>
                    <DialogDescription>
                        Invite one or more people by email. They'll all get the
                        access you choose below.
                    </DialogDescription>
                </DialogHeader>

                <Form
                    {...store.form({ organization: organization.slug })}
                    resetOnSuccess
                    disableWhileProcessing
                    onSuccess={() => {
                        onOpenChange(false);
                        reset();
                    }}
                    className="grid gap-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label>Email addresses</Label>
                                <div
                                    ref={emailListRef}
                                    className="grid max-h-36 gap-2 overflow-y-auto p-1 pr-2"
                                >
                                    {emailRows.map((rowId, index) => (
                                        <div key={rowId}>
                                            <div className="flex gap-2">
                                                <Input
                                                    type="email"
                                                    name="emails[]"
                                                    placeholder="email@example.com"
                                                    required
                                                />
                                                {emailRows.length > 1 && (
                                                    <Button
                                                        type="button"
                                                        variant="destructive-soft"
                                                        size="icon-sm"
                                                        className="text-muted-foreground hover:text-destructive"
                                                        onClick={() =>
                                                            setEmailRows(
                                                                (rows) =>
                                                                    rows.filter(
                                                                        (id) =>
                                                                            id !==
                                                                            rowId,
                                                                    ),
                                                            )
                                                        }
                                                    >
                                                        <X className="text-destructive" />
                                                        <span className="sr-only">
                                                            Remove email
                                                        </span>
                                                    </Button>
                                                )}
                                            </div>
                                            <InputError
                                                message={
                                                    errors[`emails.${index}`]
                                                }
                                            />
                                        </div>
                                    ))}
                                </div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="w-fit"
                                    onClick={addEmailRow}
                                >
                                    <Plus />
                                    Add another email
                                </Button>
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
                                            openCustomRoleDialog();
                                        } else {
                                            setCustomRoleName('');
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
                                                {customRoleName ? (
                                                    <>
                                                        <p className="text-sm font-medium">
                                                            {customRoleName}
                                                        </p>
                                                        <p className="text-sm text-muted-foreground">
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
                                                    </>
                                                ) : (
                                                    <p className="text-sm text-muted-foreground">
                                                        No custom role
                                                        configured yet.
                                                    </p>
                                                )}
                                            </div>
                                        </div>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={openCustomRoleDialog}
                                        >
                                            {customRoleName ? (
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
                                        message={
                                            errors.custom_role_name ??
                                            errors.permissions
                                        }
                                    />

                                    <input
                                        type="hidden"
                                        name="custom_role_name"
                                        value={customRoleName}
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

                            <CustomRoleDialog
                                key={customRoleDialogKey}
                                open={customRoleDialogOpen}
                                onOpenChange={setCustomRoleDialogOpen}
                                permissions={permissions}
                                name={customRoleName}
                                permissionKeys={customPermissionKeys}
                                onSave={(name, permissionKeys) => {
                                    setCustomRoleName(name);
                                    setCustomPermissionKeys(permissionKeys);
                                }}
                            />

                            <DialogFooter>
                                <Button type="submit">
                                    {processing && <Spinner />}
                                    Send invitation
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
