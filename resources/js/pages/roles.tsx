import { Head, router, usePage } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import CustomRoleSheet from '@/components/custom-role-sheet';
import DeleteRoleDialog from '@/components/delete-role-dialog';
import { Button } from '@/components/ui/button';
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
    isDefault: boolean;
    blockedPermissions: string[];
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
    const [creatingRole, setCreatingRole] = useState(false);
    const [createRoleErrors, setCreateRoleErrors] = useState<
        Partial<Record<string, string>>
    >({});
    const [deletingRole, setDeletingRole] = useState<Role | null>(null);

    function openCreateRoleDialog() {
        setCreateRoleErrors({});
        setCreateRoleDialogOpen(true);
    }

    function createRole(permissionKeys: string[], name?: string) {
        if (!currentOrganization || !name) {
            return;
        }

        setCreatingRole(true);

        router.post(
            storeRole.url({ organization: currentOrganization.slug }),
            { name, permissions: permissionKeys },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setCreateRoleErrors({});
                    setCreateRoleDialogOpen(false);
                },
                onError: (errors) => setCreateRoleErrors(errors),
                onFinish: () => setCreatingRole(false),
            },
        );
    }

    function renameRole(roleId: number, name: string, currentName: string) {
        if (!currentOrganization || !name.trim()) {
            return;
        }

        if (name.trim() === currentName) {
            return;
        }

        router.patch(
            updateRoleName.url({
                organization: currentOrganization.slug,
                role: roleId,
            }),
            { name: name.trim() },
            {
                preserveScroll: true,
                onError: (errors) => {
                    toast.error(errors.name ?? 'Could not update the role.');
                },
            },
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

            <div className="flex flex-col gap-4 @min-[640px]:flex-row @min-[640px]:items-center @min-[640px]:justify-between">
                <div>
                    <h1 className="text-xl font-semibold tracking-[-0.5px] text-slate-900 dark:text-slate-50">
                        Roles
                    </h1>
                    <p className="pt-0.5 text-sm text-slate-400">
                        See what each role can do in your organization
                    </p>
                </div>
                {can.organization.manageRoles && (
                    <Button type="button" onClick={openCreateRoleDialog}>
                        <Plus />
                        Create Role
                    </Button>
                )}
            </div>

            <CustomRoleSheet
                open={createRoleDialogOpen}
                onOpenChange={setCreateRoleDialogOpen}
                permissions={permissions}
                name=""
                permissionKeys={[]}
                onSave={createRole}
                errors={createRoleErrors}
                processing={creatingRole}
            />

            {currentOrganization && deletingRole && (
                <DeleteRoleDialog
                    open={deletingRole !== null}
                    onOpenChange={(open) => {
                        if (!open) {
                            setDeletingRole(null);
                        }
                    }}
                    organization={{ slug: currentOrganization.slug }}
                    role={deletingRole}
                />
            )}

            <Table className="table-fixed">
                <TableHeader>
                    <TableRow>
                        <TableHead className="w-62">Permission</TableHead>
                        {roles.map((role) =>
                            editingRoleId === role.id ? (
                                <TableHead key={role.value} className="w-40">
                                    <Input
                                        autoFocus
                                        value={draftName}
                                        onChange={(event) =>
                                            setDraftName(event.target.value)
                                        }
                                        onBlur={() => {
                                            renameRole(
                                                role.id,
                                                draftName,
                                                role.label,
                                            );
                                            setEditingRoleId(null);
                                        }}
                                        onKeyDown={(event) => {
                                            if (event.key === 'Enter') {
                                                event.currentTarget.blur();
                                            }

                                            if (event.key === 'Escape') {
                                                setEditingRoleId(null);
                                            }
                                        }}
                                        className="w-[90%]"
                                    />
                                </TableHead>
                            ) : (
                                <TableHead
                                    key={role.value}
                                    className="w-40 break-words whitespace-normal"
                                >
                                    <span
                                        className={
                                            !role.isLocked &&
                                            can.organization.manageRoles
                                                ? 'cursor-pointer underline decoration-slate-400/50 decoration-dotted underline-offset-4'
                                                : undefined
                                        }
                                        onClick={() => {
                                            if (
                                                !can.organization.manageRoles ||
                                                role.isLocked
                                            ) {
                                                return;
                                            }

                                            setDraftName(role.label);
                                            setEditingRoleId(role.id);
                                        }}
                                    >
                                        {role.label}
                                    </span>
                                    {can.organization.manageRoles &&
                                        !role.isDefault && (
                                            <button
                                                type="button"
                                                aria-label={`Delete ${role.label}`}
                                                data-test="delete-role-button"
                                                className="ml-1.5 inline-flex cursor-pointer align-middle text-slate-400 hover:text-danger-500"
                                                onClick={() =>
                                                    setDeletingRole(role)
                                                }
                                            >
                                                <Trash2 className="size-3.5" />
                                            </button>
                                        )}
                                </TableHead>
                            ),
                        )}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {permissions.map((permission) => (
                        <TableRow key={permission.key}>
                            <TableCell className="w-55">
                                <div className="font-semibold text-slate-900 dark:text-slate-50">
                                    {permission.label}
                                </div>
                                <div className="text-xs tracking-[0.3px] text-slate-400">
                                    {permission.description}
                                </div>
                            </TableCell>
                            {roles.map((role) => (
                                <TableCell key={role.value}>
                                    <Switch
                                        checked={
                                            role.permissions[permission.key]
                                        }
                                        disabled={
                                            !can.organization.manageRoles ||
                                            role.isLocked ||
                                            role.blockedPermissions.includes(
                                                permission.key,
                                            )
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
                    <TableRow className="hover:bg-transparent">
                        <TableCell
                            colSpan={roles.length + 1}
                            className="text-xs text-slate-500 dark:text-slate-400"
                        >
                            Owner permissions are fixed. Owners and workspace
                            admins only see the admin dashboard, so they can't
                            get the user or team dashboard.
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </>
    );
}
