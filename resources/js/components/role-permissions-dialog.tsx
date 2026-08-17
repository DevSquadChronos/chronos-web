import { Settings2, ShieldCheck, Trash2, Users } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Separator } from '@/components/ui/separator';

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

const PERMISSION_ICONS: Record<string, LucideIcon> = {
    'manage organization': Settings2,
    'manage members': Users,
    'manage roles': ShieldCheck,
    'delete organization': Trash2,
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
                            const Icon =
                                PERMISSION_ICONS[permission.key] ?? ShieldCheck;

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
