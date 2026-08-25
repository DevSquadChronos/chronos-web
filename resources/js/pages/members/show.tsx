import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Lock } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import AssignOwnerDialog from '@/components/members/assign-owner-dialog';
import { Card, CardContent } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Separator } from '@/components/ui/separator';
import { Switch } from '@/components/ui/switch';
import UserAvatar from '@/components/user-avatar';
import { getPermissionIcon } from '@/lib/permission-icons';
import { OWNER_ROLE } from '@/lib/roles';
import { cn } from '@/lib/utils';
import { index as membersIndex } from '@/routes/members';
import { update as updatePermission } from '@/routes/members/permissions';
import { update as updateRole } from '@/routes/members/role';
import type { Organization } from '@/types';

type Member = {
    id: number;
    name: string;
    email: string;
    avatar: string | null;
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
    const [ownerConfirmationOpen, setOwnerConfirmationOpen] = useState(false);
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );
    const roleLabel =
        roles.find((role) => role.value === member.role)?.label ?? member.role;
    const grantedCount = permissions.filter(
        (permission) => permission.granted,
    ).length;

    function changeRole(role: string) {
        if (!currentOrganization) {
            return;
        }

        if (role === OWNER_ROLE) {
            setOwnerConfirmationOpen(true);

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

            {currentOrganization && (
                <Link
                    href={membersIndex.url({
                        organization: currentOrganization.slug,
                    })}
                    className="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-3.5" />
                    Back to members
                </Link>
            )}

            <Card>
                <CardContent className="grid gap-6">
                    <div className="flex items-center gap-4">
                        <UserAvatar
                            user={member}
                            className="size-12"
                            fallbackClassName="text-base"
                        />
                        <div>
                            <div className="flex items-center gap-2">
                                <h1 className="text-2xl font-bold">
                                    {member.name}
                                </h1>
                                <span className="rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium text-muted-foreground">
                                    {roleLabel}
                                </span>
                            </div>
                            <p className="mt-0.5 text-muted-foreground">
                                {member.email}
                            </p>
                        </div>
                    </div>

                    <Separator />

                    {!canEdit && lockedReason && (
                        <div className="flex items-center gap-3 rounded-lg bg-muted/60 p-3 text-sm text-muted-foreground">
                            <Lock className="size-4 shrink-0" />
                            {LOCKED_REASON_MESSAGES[lockedReason]}
                        </div>
                    )}

                    <div className="grid gap-2">
                        <Label htmlFor="role">Assign role</Label>
                        <Select
                            value={member.role}
                            onValueChange={changeRole}
                            disabled={!canEdit}
                        >
                            <SelectTrigger
                                id="role"
                                className="w-full max-w-sm"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {roles.map((role) => (
                                    <SelectItem
                                        key={role.value}
                                        value={role.value}
                                    >
                                        {role.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <p className="text-sm text-muted-foreground">
                            Changes what {member.name.split(' ')[0]} can do
                            across the organization.
                        </p>
                    </div>

                    <Separator />

                    <div>
                        <Heading
                            variant="small"
                            title="Permissions"
                            description={`${grantedCount} of ${permissions.length} granted`}
                        />
                        <div className="mt-2 space-y-1">
                            {permissions.map((permission) => {
                                const Icon = getPermissionIcon(permission.key);

                                return (
                                    <div
                                        key={permission.key}
                                        className={cn(
                                            'flex items-center gap-3 rounded-lg px-3 py-2.5',
                                            permission.granted &&
                                                'bg-primary/5',
                                        )}
                                    >
                                        <div
                                            className={cn(
                                                'flex size-9 shrink-0 items-center justify-center rounded-full',
                                                permission.granted
                                                    ? 'bg-primary/10 text-primary'
                                                    : 'bg-muted text-muted-foreground',
                                            )}
                                        >
                                            <Icon className="size-4" />
                                        </div>
                                        <div className="flex-1">
                                            <p
                                                className={cn(
                                                    'flex items-center gap-2 text-sm font-medium',
                                                    !permission.granted &&
                                                        'text-muted-foreground',
                                                )}
                                            >
                                                {permission.label}
                                                {permission.overridden && (
                                                    <span className="rounded-full bg-primary/10 px-2 py-0.5 text-xs font-normal text-primary">
                                                        Individually set
                                                    </span>
                                                )}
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
                                                    checked,
                                                )
                                            }
                                        />
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                </CardContent>
            </Card>

            {currentOrganization && (
                <AssignOwnerDialog
                    open={ownerConfirmationOpen}
                    onOpenChange={setOwnerConfirmationOpen}
                    organization={{ slug: currentOrganization.slug }}
                    member={{ id: member.id, name: member.name }}
                />
            )}
        </>
    );
}
