import { Head, router, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import CustomRoleDialog from '@/components/custom-role-dialog';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { store as storeRole, update as updateRoleName } from '@/routes/roles';
import { update as updateRolePermission } from '@/routes/roles/permissions';
import type { Organization } from '@/types';

type Permission = {
    key: string;
    label: string;
    description: string;
};

type Role = {
    id: number;
    value: string;
    label: string;
    isLocked: boolean;
    permissions: Record<string, boolean>;
};

type Props = {
    readonly permissions: Permission[];
    readonly roles: Role[];
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
    can: {
        organization: {
            manageRoles: boolean;
        };
    };
};

export default function Roles({ permissions, roles }: Props) {
    const { organizations, currentOrganizationId, can } =
        usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );
    const [editingRoleId, setEditingRoleId] = useState<number | null>(null);
    const [draftName, setDraftName] = useState('');
    const [createRoleDialogOpen, setCreateRoleDialogOpen] = useState(false);

    function createRole(permissionKeys: string[], name?: string) {
        if (!currentOrganization || !name) {
            return;
        }

        router.post(
            storeRole.url({ organization: currentOrganization.slug }),
            { name, permissions: permissionKeys },
            { preserveScroll: true },
        );
    }

    function renameRole(roleId: number, name: string) {
        if (!currentOrganization || !name.trim()) {
            return;
        }

        router.patch(
            updateRoleName.url({
                organization: currentOrganization.slug,
                role: roleId,
            }),
            { name: name.trim() },
            { preserveScroll: true },
        );
    }

    function togglePermission(
        roleId: number,
        permissionKey: string,
        granted: boolean,
    ) {
        if (!currentOrganization) {
            return;
        }

        router.patch(
            updateRolePermission.url({
                organization: currentOrganization.slug,
                role: roleId,
            }),
            { permission: permissionKey, granted },
            { preserveScroll: true },
        );
    }

    return (
        <>
            <Head title="Role permissions" />

            <div className="flex items-start justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-bold">Role permissions</h1>
                    <p className="mt-2 text-muted-foreground">
                        See what each role can do in your organization
                    </p>
                </div>
                {can.organization.manageRoles && (
                    <Button
                        type="button"
                        onClick={() => setCreateRoleDialogOpen(true)}
                    >
                        <Plus />
                        Create role
                    </Button>
                )}
            </div>

            <CustomRoleDialog
                open={createRoleDialogOpen}
                onOpenChange={setCreateRoleDialogOpen}
                permissions={permissions}
                name=""
                permissionKeys={[]}
                onSave={createRole}
            />

            <Card>
                <CardContent>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Permission</TableHead>
                                {roles.map((role) =>
                                    editingRoleId === role.id ? (
                                        <TableHead
                                            key={role.value}
                                            className="text-center"
                                        >
                                            <Input
                                                autoFocus
                                                value={draftName}
                                                onChange={(event) =>
                                                    setDraftName(
                                                        event.target.value,
                                                    )
                                                }
                                                onBlur={() => {
                                                    renameRole(
                                                        role.id,
                                                        draftName,
                                                    );
                                                    setEditingRoleId(null);
                                                }}
                                                onKeyDown={(event) => {
                                                    if (event.key === 'Enter') {
                                                        event.currentTarget.blur();
                                                    }

                                                    if (
                                                        event.key === 'Escape'
                                                    ) {
                                                        setEditingRoleId(null);
                                                    }
                                                }}
                                                className="min-w-40 text-center"
                                            />
                                        </TableHead>
                                    ) : (
                                        <TableHead
                                            key={role.value}
                                            className="text-center"
                                            onClick={() => {
                                                if (
                                                    !can.organization
                                                        .manageRoles ||
                                                    role.isLocked
                                                ) {
                                                    return;
                                                }

                                                setDraftName(role.label);
                                                setEditingRoleId(role.id);
                                            }}
                                        >
                                            <span
                                                className={
                                                    !role.isLocked &&
                                                    can.organization.manageRoles
                                                        ? 'cursor-pointer underline decoration-muted-foreground/50 decoration-dotted underline-offset-4'
                                                        : undefined
                                                }
                                            >
                                                {role.label}
                                            </span>
                                        </TableHead>
                                    ),
                                )}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {permissions.map((permission) => (
                                <TableRow key={permission.key}>
                                    <TableCell>
                                        <div className="font-medium">
                                            {permission.label}
                                        </div>
                                        <div className="text-muted-foreground">
                                            {permission.description}
                                        </div>
                                    </TableCell>
                                    {roles.map((role) => (
                                        <TableCell
                                            key={role.value}
                                            className="text-center"
                                        >
                                            <Switch
                                                checked={
                                                    role.permissions[
                                                        permission.key
                                                    ]
                                                }
                                                disabled={
                                                    !can.organization
                                                        .manageRoles ||
                                                    role.isLocked
                                                }
                                                onCheckedChange={(checked) =>
                                                    togglePermission(
                                                        role.id,
                                                        permission.key,
                                                        checked,
                                                    )
                                                }
                                            />
                                        </TableCell>
                                    ))}
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>

                    <p className="mt-6 text-sm text-muted-foreground">
                        Owners always have every permission.
                    </p>
                </CardContent>
            </Card>
        </>
    );
}
