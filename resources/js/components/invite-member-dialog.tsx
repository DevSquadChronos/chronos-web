import { Form } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
};

export default function InviteMemberDialog({
    open,
    onOpenChange,
    organization,
    roles,
    permissions,
}: Props) {
    const [emailRows, setEmailRows] = useState<number[]>([0]);
    const [selectedRole, setSelectedRole] = useState<string>('');
    const [customRoleName, setCustomRoleName] = useState<string>('');
    const emailListRef = useRef<HTMLDivElement>(null);
    const shouldScrollToBottom = useRef(false);

    function reset() {
        setEmailRows([0]);
        setSelectedRole('');
        setCustomRoleName('');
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
                                    className="grid max-h-36 gap-2 overflow-y-scroll p-1"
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
                                                        size="sm"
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
                                                        Remove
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

                                        if (value !== 'custom') {
                                            setCustomRoleName('');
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
                                        <SelectItem value="custom">
                                            Custom role…
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.role} />
                            </div>

                            {selectedRole === 'custom' && (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="custom_role_name">
                                            Custom role name
                                        </Label>
                                        <Input
                                            id="custom_role_name"
                                            name="custom_role_name"
                                            placeholder="e.g., Manager, Team Lead"
                                            value={customRoleName}
                                            onChange={(event) =>
                                                setCustomRoleName(
                                                    event.target.value,
                                                )
                                            }
                                            required
                                        />
                                        <InputError
                                            message={errors.custom_role_name}
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label>Permissions</Label>
                                        {permissions.map((permission) => (
                                            <div
                                                key={permission.key}
                                                className="flex items-start gap-2"
                                            >
                                                <Checkbox
                                                    id={`permission-${permission.key}`}
                                                    name="permissions[]"
                                                    value={permission.key}
                                                />
                                                <Label
                                                    htmlFor={`permission-${permission.key}`}
                                                    className="font-normal"
                                                >
                                                    {permission.label}
                                                    <span className="block text-muted-foreground">
                                                        {permission.description}
                                                    </span>
                                                </Label>
                                            </div>
                                        ))}
                                        <p className="text-sm text-muted-foreground">
                                            This creates a new role that will be
                                            available to assign to other members
                                            later.
                                        </p>
                                        <InputError
                                            message={errors.permissions}
                                        />
                                    </div>
                                </>
                            )}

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
