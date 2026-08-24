import { Head, router, usePage } from '@inertiajs/react';
import { Card, CardContent } from '@/components/ui/card';
import { Switch } from '@/components/ui/switch';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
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

            <div>
                <h1 className="text-2xl font-bold">Role permissions</h1>
                <p className="mt-2 text-muted-foreground">
                    See what each role can do in your organization
                </p>
            </div>

            <Card>
                <CardContent>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Permission</TableHead>
                                {roles.map((role) => (
                                    <TableHead
                                        key={role.value}
                                        className="text-center"
                                    >
                                        {role.label}
                                    </TableHead>
                                ))}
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
