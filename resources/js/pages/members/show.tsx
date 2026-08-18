import { Head, router, usePage } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Card, CardContent } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { getPermissionIcon } from '@/lib/permission-icons';
import { update as updatePermission } from '@/routes/members/permissions';
import { update as updateRole } from '@/routes/members/role';
import type { Organization } from '@/types';

type Member = {
    id: number;
    name: string;
    email: string;
    role: string;
};

type RoleOption = {
    value: string;
    label: string;
};

type Permission = {
    key: string;
    label: string;
    description: string;
    granted: boolean;
    overridden: boolean;
};

type LockedReason = 'owner' | 'self' | null;

type Props = {
    readonly member: Member;
    readonly canEdit: boolean;
    readonly lockedReason: LockedReason;
    readonly roles: RoleOption[];
    readonly permissions: Permission[];
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

const LOCKED_REASON_MESSAGES: Record<Exclude<LockedReason, null>, string> = {
    owner: "An Owner's role and permissions cannot be changed.",
    self: 'You cannot change your own role or permissions.',
};

export default function MemberShow({
    member,
    canEdit,
    lockedReason,
    roles,
    permissions,
}: Props) {
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );

    function changeRole(role: string) {
        if (!currentOrganization) {
            return;
        }

        router.patch(
            updateRole.url({
                organization: currentOrganization.slug,
                user: member.id,
            }),
            { role },
            { preserveScroll: true },
        );
    }

    function togglePermission(key: string, granted: boolean) {
        if (!currentOrganization) {
            return;
        }

        router.patch(
            updatePermission.url({
                organization: currentOrganization.slug,
                user: member.id,
            }),
            { permission: key, granted },
            { preserveScroll: true },
        );
    }

    return (
        <>
            <Head title={member.name} />

            <div>
                <h1 className="text-2xl font-bold">{member.name}</h1>
                <p className="mt-2 text-muted-foreground">{member.email}</p>
            </div>

            {!canEdit && lockedReason && (
                <p className="text-sm text-muted-foreground">
                    {LOCKED_REASON_MESSAGES[lockedReason]}
                </p>
            )}

            <Card>
                <CardContent className="grid gap-2">
                    <Label htmlFor="role">Role</Label>
                    <Select
                        value={member.role}
                        onValueChange={changeRole}
                        disabled={!canEdit}
                    >
                        <SelectTrigger id="role" className="w-full max-w-sm">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {roles.map((role) => (
                                <SelectItem key={role.value} value={role.value}>
                                    {role.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </CardContent>
            </Card>

            <Card>
                <CardContent>
                    <Heading variant="small" title="Permissions" />
                    <div className="grid gap-2">
                        {permissions.map((permission) => {
                            const Icon = getPermissionIcon(permission.key);

                            return (
                                <div
                                    key={permission.key}
                                    className="flex items-center gap-3 rounded-lg border p-3"
                                >
                                    <div className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                                        <Icon className="size-4" />
                                    </div>
                                    <div className="flex-1">
                                        <p className="flex items-center gap-2 text-sm font-medium">
                                            {permission.label}
                                            <span
                                                className={
                                                    permission.overridden
                                                        ? 'rounded-full bg-primary/10 px-2 py-0.5 text-xs font-normal text-primary'
                                                        : 'rounded-full bg-muted px-2 py-0.5 text-xs font-normal text-muted-foreground'
                                                }
                                            >
                                                {permission.overridden
                                                    ? 'Individually set'
                                                    : 'From role'}
                                            </span>
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {permission.description}
                                        </p>
                                    </div>
                                    <Switch
                                        checked={permission.granted}
                                        disabled={!canEdit}
                                        onCheckedChange={(checked) =>
                                            togglePermission(
                                                permission.key,
                                                checked === true,
                                            )
                                        }
                                    />
                                </div>
                            );
                        })}
                    </div>
                </CardContent>
            </Card>
        </>
    );
}
