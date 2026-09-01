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
import { Label } from '@/components/ui/label';
import { getPermissionIcon } from '@/lib/permission-icons';

type Permission = {
    key: string;
    label: string;
    description: string;
};

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly permissions: Permission[];
    readonly permissionKeys: string[];
    readonly onSave: (name: string, permissionKeys: string[]) => void;
};

export default function CustomRoleDialog({
    open,
    onOpenChange,
    permissions,
    permissionKeys,
    onSave,
}: Props) {
    const [draftPermissionKeys, setDraftPermissionKeys] =
        useState(permissionKeys);

    function togglePermission(key: string, checked: boolean) {
        setDraftPermissionKeys((keys) =>
            checked ? [...keys, key] : keys.filter((k) => k !== key),
        );
    }

    function handleSave() {
        onSave(draftPermissionKeys);
        onOpenChange(false);
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent showOverlay={false}>
                <DialogHeader>
                    <DialogTitle>Custom permissions</DialogTitle>
                    <DialogDescription>
                        Choose the permissions this person gets. They apply only
                        to this invite and aren't saved as a reusable role.
                    </DialogDescription>
                </DialogHeader>

                <div className="grid gap-2">
                    <Label>Permissions</Label>
                    <div className="grid max-h-80 gap-2 overflow-y-auto p-1 pr-2">
                        {permissions.map((permission) => {
                            const Icon = getPermissionIcon(permission.key);
                            const checked = draftPermissionKeys.includes(
                                permission.key,
                            );

                            return (
                                <Label
                                    key={permission.key}
                                    htmlFor={`custom-permission-${permission.key}`}
                                    className="flex cursor-pointer items-start gap-3 rounded-lg border p-3 font-normal transition-colors hover:bg-accent/50 has-data-[state=checked]:border-primary has-data-[state=checked]:bg-primary/5"
                                >
                                    <div className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                                        <Icon className="size-4" />
                                    </div>
                                    <div className="flex-1">
                                        <p className="text-sm font-medium">
                                            {permission.label}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {permission.description}
                                        </p>
                                    </div>
                                    <Checkbox
                                        id={`custom-permission-${permission.key}`}
                                        checked={checked}
                                        onCheckedChange={(value) =>
                                            togglePermission(
                                                permission.key,
                                                value === true,
                                            )
                                        }
                                        className="mt-1"
                                    />
                                </Label>
                            );
                        })}
                    </div>
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                    >
                        Cancel
                    </Button>
                    <Button type="button" onClick={handleSave}>
                        Save
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
