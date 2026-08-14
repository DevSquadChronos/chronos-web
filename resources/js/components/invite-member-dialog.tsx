import { Form } from '@inertiajs/react';
import { useState } from 'react';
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
    const [accessType, setAccessType] = useState<'role' | 'custom'>('role');

    function reset() {
        setEmailRows([0]);
        setAccessType('role');
    }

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
                                {emailRows.map((rowId, index) => (
                                    <div key={rowId} className="grid gap-1">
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
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        setEmailRows((rows) =>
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
                                            message={errors[`emails.${index}`]}
                                        />
                                    </div>
                                ))}
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="w-fit"
                                    onClick={() =>
                                        setEmailRows((rows) => [
                                            ...rows,
                                            rows.length === 0
                                                ? 0
                                                : Math.max(...rows) + 1,
                                        ])
                                    }
                                >
                                    Add another email
                                </Button>
                                <InputError message={errors.emails} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="access_type">Access</Label>
                                <select
                                    id="access_type"
                                    name="access_type"
                                    value={accessType}
                                    onChange={(event) =>
                                        setAccessType(
                                            event.target.value as
                                                | 'role'
                                                | 'custom',
                                        )
                                    }
                                    className="h-9 rounded-md border border-input bg-transparent px-3 text-sm"
                                >
                                    <option value="role">
                                        Use an existing role
                                    </option>
                                    <option value="custom">Custom…</option>
                                </select>
                            </div>

                            {accessType === 'role' ? (
                                <div className="grid gap-2">
                                    <Label htmlFor="role">Role</Label>
                                    <select
                                        id="role"
                                        name="role"
                                        required
                                        defaultValue=""
                                        className="h-9 rounded-md border border-input bg-transparent px-3 text-sm"
                                    >
                                        <option value="" disabled>
                                            Select a role…
                                        </option>
                                        {roles.map((role) => (
                                            <option
                                                key={role.value}
                                                value={role.value}
                                            >
                                                {role.label}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.role} />
                                </div>
                            ) : (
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
                                        This custom set only applies to this
                                        invitation — it won't be saved as a
                                        reusable role.
                                    </p>
                                    <InputError message={errors.permissions} />
                                </div>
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
