import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Separator } from '@/components/ui/separator';
import { getPermissionIcon } from '@/lib/permission-icons';

type Permission = {
    key: string;
    label: string;
    description: string;
};

type Props = {
    role: string;
    permissionKeys: string[];
    permissions: Permission[];
};

export default function RolePermissionsDialog({
    role,
    permissionKeys,
    permissions,
}: Props) {
    const grantedPermissions = permissions.filter((permission) =>
        permissionKeys.includes(permission.key),
    );

    return (
        <Dialog>
            <DialogTrigger className="cursor-pointer bg-transparent p-0 text-left font-normal underline-offset-4 hover:underline">
                {role}
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{role}</DialogTitle>
                    <DialogDescription>
                        Permissions granted by this role.
                    </DialogDescription>
                </DialogHeader>

                <Separator />

                {grantedPermissions.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        This role doesn't grant any permissions.
                    </p>
                ) : (
                    <ul className="grid gap-4">
                        {grantedPermissions.map((permission) => {
                            const Icon = getPermissionIcon(permission.key);

                            return (
                                <li
                                    key={permission.key}
                                    className="flex items-start gap-3"
                                >
                                    <div className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                                        <Icon className="size-4" />
                                    </div>
                                    <div>
                                        <p className="text-sm font-medium">
                                            {permission.label}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {permission.description}
                                        </p>
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                )}
            </DialogContent>
        </Dialog>
    );
}
