import { router, useForm } from '@inertiajs/react';
import { Globe, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import CustomRoleSheet from '@/components/custom-role-sheet';
import InputError from '@/components/input-error';
import { localizePermissions } from '@/components/members/permission-copy';
import RemoveAllowedDomainDialog from '@/components/members/remove-allowed-domain-dialog';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useFormat } from '@/lib/format';
import { store } from '@/routes/allowed-domains';
import { store as storeRole } from '@/routes/roles';
import type { AllowedDomain, Permission, RoleOption } from '@/types/members';

type Props = {
    readonly allowedDomains: AllowedDomain[];
    readonly selfJoinRoles: RoleOption[];
    readonly permissions: Permission[];
    readonly canCreateRole: boolean;
    readonly organizationSlug: string;
};

export default function AllowedDomainsTab({
    allowedDomains,
    selfJoinRoles,
    permissions,
    canCreateRole,
    organizationSlug,
}: Props) {
    const { t } = useTranslation();
    const { date } = useFormat();
    const localizedPermissions = localizePermissions(permissions, (key) =>
        t(key),
    );
    const [confirmingPublic, setConfirmingPublic] = useState(false);
    const [removing, setRemoving] = useState<AllowedDomain | null>(null);
    const [customRoleOpen, setCustomRoleOpen] = useState(false);
    const [creatingRole, setCreatingRole] = useState(false);
    const [createRoleErrors, setCreateRoleErrors] = useState<
        Partial<Record<string, string>>
    >({});

    const form = useForm({
        domain: '',
        default_role: '',
        allow_public: false,
    });

    function chooseRole(value: string) {
        if (value === 'custom') {
            setCreateRoleErrors({});
            setCustomRoleOpen(true);

            return;
        }

        form.setData('default_role', value);
    }

    function createRole(permissionKeys: string[], name?: string) {
        setCreatingRole(true);

        router.post(
            storeRole.url({ organization: organizationSlug }),
            { name, permissions: permissionKeys },
            {
                preserveState: true,
                preserveScroll: true,
                onSuccess: (page) => {
                    const created = (
                        page.props.selfJoinRoles as RoleOption[]
                    ).find((role) => role.label === name?.trim());

                    if (created) {
                        form.setData('default_role', created.value);
                    }

                    setCreateRoleErrors({});
                    setCustomRoleOpen(false);
                },
                onError: setCreateRoleErrors,
                onFinish: () => setCreatingRole(false),
            },
        );
    }

    function submit(allowPublic: boolean) {
        form.transform((data) => ({ ...data, allow_public: allowPublic }));

        form.post(store.url({ organization: organizationSlug }), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setConfirmingPublic(false);
            },
            onError: (errors) => {
                setConfirmingPublic(errors.allow_public !== undefined);
            },
        });
    }

    return (
        <>
            <Card>
                <CardContent className="grid gap-6">
                    <div className="grid gap-1">
                        <div className="flex items-center gap-2">
                            <Globe className="size-4 text-primary" />
                            <h2 className="font-medium">
                                {t('members.domains.title')}
                            </h2>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            {t('members.domains.description')}
                        </p>
                    </div>

                    {allowedDomains.length === 0 ? (
                        <div className="flex flex-col items-center gap-2 py-10 text-center">
                            <Globe className="size-8 text-muted-foreground" />
                            <p className="font-medium">
                                {t('members.domains.emptyTitle')}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {t('members.domains.emptyDescription')}
                            </p>
                        </div>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>
                                        {t('members.domains.columns.domain')}
                                    </TableHead>
                                    <TableHead>
                                        {t('members.domains.columns.joinsAs')}
                                    </TableHead>
                                    <TableHead>
                                        {t(
                                            'members.domains.columns.approvedBy',
                                        )}
                                    </TableHead>
                                    <TableHead>
                                        {t(
                                            'members.domains.columns.approvedOn',
                                        )}
                                    </TableHead>
                                    <TableHead className="w-px">
                                        <span className="sr-only">
                                            {t('common.actions')}
                                        </span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {allowedDomains.map((allowedDomain) => (
                                    <TableRow key={allowedDomain.id}>
                                        <TableCell className="font-medium">
                                            @{allowedDomain.domain}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {allowedDomain.role}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {allowedDomain.createdBy ?? '—'}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {date(allowedDomain.createdAt, {
                                                dateStyle: 'medium',
                                            })}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon-sm"
                                                onClick={() =>
                                                    setRemoving(allowedDomain)
                                                }
                                            >
                                                <Trash2 />
                                                <span className="sr-only">
                                                    {t(
                                                        'members.domains.removeAction',
                                                        {
                                                            domain: allowedDomain.domain,
                                                        },
                                                    )}
                                                </span>
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}

                    <div className="flex flex-col gap-4 rounded-lg border p-4 sm:flex-row sm:items-start">
                        <div className="grid flex-1 gap-2">
                            <Label htmlFor="domain">
                                {t('members.domains.domainLabel')}
                            </Label>
                            <Input
                                id="domain"
                                value={form.data.domain}
                                placeholder="acme.com"
                                autoComplete="off"
                                aria-invalid={!!form.errors.domain}
                                onChange={(event) =>
                                    form.setData('domain', event.target.value)
                                }
                            />
                            <InputError message={form.errors.domain} />
                        </div>

                        <div className="grid gap-2 sm:w-56">
                            <Label htmlFor="default_role">
                                {t('members.domains.defaultRole')}
                            </Label>
                            <Select
                                value={form.data.default_role}
                                onValueChange={chooseRole}
                            >
                                <SelectTrigger
                                    id="default_role"
                                    className="w-full"
                                    aria-invalid={!!form.errors.default_role}
                                >
                                    <SelectValue
                                        placeholder={t(
                                            'members.roles.selectPlaceholder',
                                        )}
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    {selfJoinRoles.map((role) => (
                                        <SelectItem
                                            key={role.value}
                                            value={role.value}
                                        >
                                            {role.label}
                                        </SelectItem>
                                    ))}
                                    {canCreateRole && (
                                        <SelectItem value="custom">
                                            {t('members.roles.custom')}
                                        </SelectItem>
                                    )}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.default_role} />
                        </div>

                        <Button
                            type="button"
                            className="sm:mt-6"
                            disabled={form.processing}
                            onClick={() => submit(false)}
                        >
                            {form.processing ? <Spinner /> : <Plus />}
                            {t('members.domains.approve')}
                        </Button>
                    </div>
                </CardContent>
            </Card>

            <CustomRoleSheet
                open={customRoleOpen}
                onOpenChange={setCustomRoleOpen}
                permissions={localizedPermissions}
                name=""
                permissionKeys={[]}
                description={t('members.domains.roleDescription')}
                errors={createRoleErrors}
                processing={creatingRole}
                onSave={createRole}
            />

            {removing && (
                <RemoveAllowedDomainDialog
                    key={removing.id}
                    open
                    onOpenChange={(open) => {
                        if (!open) {
                            setRemoving(null);
                        }
                    }}
                    organizationSlug={organizationSlug}
                    allowedDomain={removing}
                    onSuccess={() => setRemoving(null)}
                />
            )}

            <AlertDialog
                open={confirmingPublic}
                onOpenChange={(open) => {
                    if (!open) {
                        setConfirmingPublic(false);
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            {t('members.domains.publicTitle')}
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {t('members.domains.publicDescription', {
                                domain: form.data.domain.trim(),
                            })}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>
                            {t('common.cancel')}
                        </AlertDialogCancel>
                        <AlertDialogAction onClick={() => submit(true)}>
                            {t('members.domains.allowAnyway')}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}
