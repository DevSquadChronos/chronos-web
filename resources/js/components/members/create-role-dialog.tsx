import { useState } from 'react';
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
import { getPermissionIcon } from '@/lib/permission-icons';
import type { Permission } from '@/types/members';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly permissions: Permission[];
    readonly name: string;
    readonly permissionKeys: string[];
    readonly onSave: (name: string, permissionKeys: string[]) => void;
};

export default function CreateRoleDialog({
    open,
    onOpenChange,
    permissions,
    name,
    permissionKeys,
    onSave,
}: Props) {
    const [draftName, setDraftName] = useState(name);
    const [draftPermissionKeys, setDraftPermissionKeys] =
        useState(permissionKeys);
    const [wasOpen, setWasOpen] = useState(open);

    if (open !== wasOpen) {
        setWasOpen(open);

        if (open) {
            setDraftName(name);
            setDraftPermissionKeys(permissionKeys);
        }
    }

    function togglePermission(key: string, checked: boolean) {
        setDraftPermissionKeys((keys) =>
            checked ? [...keys, key] : keys.filter((k) => k !== key),
        );
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent showOverlay={false}>
                <DialogHeader>
                    <DialogTitle>Create custom role</DialogTitle>
                    <DialogDescription>
                        Give it a name and choose what it grants. Everyone
                        joining from this domain gets this role, and it becomes
                        reusable across the organization.
                    </DialogDescription>
                </DialogHeader>

                <div className="grid gap-2">
                    <Label htmlFor="custom_role_name">Role name</Label>
                    <Input
                        id="custom_role_name"
                        value={draftName}
                        placeholder="Contractor"
                        autoComplete="off"
                        onChange={(event) => setDraftName(event.target.value)}
                    />
                </div>

                <div className="grid gap-2">
                    <Label>Permissions</Label>
                    {permissions.map((permission) => {
                        const Icon = getPermissionIcon(permission.key);

                        return (
                            <Label
                                key={permission.key}
                                className="flex items-start gap-3 rounded-lg border p-3 font-normal"
                            >
                                <Checkbox
                                    checked={draftPermissionKeys.includes(
                                        permission.key,
                                    )}
                                    onCheckedChange={(checked) =>
                                        togglePermission(
                                            permission.key,
                                            checked === true,
                                        )
                                    }
                                />
                                <Icon className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                                <span className="grid gap-1">
                                    <span className="text-sm font-medium">
                                        {permission.label}
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {permission.description}
                                    </span>
                                </span>
                            </Label>
                        );
                    })}
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        disabled={draftName.trim() === ''}
                        onClick={() => {
                            onSave(draftName.trim(), draftPermissionKeys);
                            onOpenChange(false);
                        }}
                    >
                        Save role
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
