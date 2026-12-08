import { Head, router, usePage } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import CustomRoleSheet from '@/components/custom-role-sheet';
import DeleteRoleDialog from '@/components/delete-role-dialog';
import PageHeader from '@/components/page-header';
import TruncatedText from '@/components/truncated-text';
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
    lockedPermissions: string[];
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
    const { t } = useTranslation();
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
                    toast.error(errors.name ?? t('Could not update the role.'));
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
            <Head title={t('Role permissions')} />

            <PageHeader
                title={t('Roles')}
                description={t(
                    'See what each role can do in your organization',
                )}
                actions={
                    can.organization.manageRoles && (
                        <Button
                            type="button"
                            size="sm"
                            onClick={openCreateRoleDialog}
                        >
                            <Plus />
                            {t('Create Role')}
                        </Button>
                    )
                }
            />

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
                        <TableHead className="w-62">
                            {t('Permission')}
                        </TableHead>
                        {roles.map((role) =>
                            editingRoleId === role.id ? (
                                <TableHead key={role.value} className="w-40">
                                    <Input
                                        autoFocus
                                        maxLength={50}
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
                                    className="w-40 whitespace-normal"
                                >
                                    <div className="flex items-center gap-1.5">
                                        {can.organization.manageRoles &&
                                        !role.isLocked ? (
                                            <button
                                                type="button"
                                                className="min-w-0 cursor-pointer text-left underline decoration-white/50 decoration-dotted underline-offset-4"
                                                onClick={() => {
                                                    setDraftName(role.label);
                                                    setEditingRoleId(role.id);
                                                }}
                                            >
                                                <TruncatedText
                                                    text={role.label}
                                                    className="line-clamp-2 break-words"
                                                />
                                            </button>
                                        ) : (
                                            <TruncatedText
                                                text={role.label}
                                                className="line-clamp-2 min-w-0 break-words"
                                            />
                                        )}
                                        {can.organization.manageRoles &&
                                            !role.isDefault && (
                                                <button
                                                    type="button"
                                                    aria-label={t(
                                                        'Delete {{name}}',
                                                        { name: role.label },
                                                    )}
                                                    data-test="delete-role-button"
                                                    className="inline-flex shrink-0 cursor-pointer text-white/60 hover:text-danger-400"
                                                    onClick={() =>
                                                        setDeletingRole(role)
                                                    }
                                                >
                                                    <Trash2 className="size-3.5" />
                                                </button>
                                            )}
                                    </div>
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
                                            role.lockedPermissions.includes(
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
                            {t(
                                'Owner permissions are fixed. Owners and workspace admins always see the admin dashboard, and never the user or team dashboard.',
                            )}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </>
    );
}
