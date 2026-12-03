import { router, useForm } from '@inertiajs/react';
import { Globe, Plus, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import CustomRoleSheet from '@/components/custom-role-sheet';
import InputError from '@/components/input-error';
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
    const [confirmingPublic, setConfirmingPublic] = useState<string | null>(
        null,
    );
    const [removing, setRemoving] = useState<AllowedDomain | null>(null);
    const [customRoleOpen, setCustomRoleOpen] = useState(false);
    const isOpeningCustomRoleSheet = useRef(false);
    const defaultRoleTriggerRef = useRef<HTMLButtonElement>(null);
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
            isOpeningCustomRoleSheet.current = true;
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
                setConfirmingPublic(null);
            },
            onError: (errors) => {
                setConfirmingPublic(errors.allow_public ?? null);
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
                                Google organization access
                            </h2>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            Approve a Google Workspace domain and everyone
                            signing in with a Google account on that domain can
                            join this organization — no invite needed.
                        </p>
                    </div>

                    {allowedDomains.length === 0 ? (
                        <div className="flex flex-col items-center gap-2 py-10 text-center">
                            <Globe className="size-8 text-muted-foreground" />
                            <p className="font-medium">No domains yet</p>
                            <p className="text-sm text-muted-foreground">
                                Until you approve one, people can only join by
                                invitation.
                            </p>
                        </div>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Domain</TableHead>
                                    <TableHead>Joins as</TableHead>
                                    <TableHead>Approved by</TableHead>
                                    <TableHead>Approved on</TableHead>
                                    <TableHead className="w-px">
                                        <span className="sr-only">Actions</span>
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
                                            {allowedDomain.createdAt}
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
                                                    {`Remove @${allowedDomain.domain}`}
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
                                Google Workspace domain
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
                            <Label htmlFor="default_role">Default role</Label>
                            <Select
                                value={form.data.default_role}
                                onValueChange={chooseRole}
                            >
                                <SelectTrigger
                                    ref={defaultRoleTriggerRef}
                                    id="default_role"
                                    className="w-full"
                                    aria-invalid={!!form.errors.default_role}
                                >
                                    <SelectValue placeholder="Select a role…" />
                                </SelectTrigger>
                                <SelectContent
                                    onCloseAutoFocus={(event) => {
                                        // Returning focus to the trigger would blur the custom role name field the sheet just focused, flagging it as empty before the user types.
                                        if (isOpeningCustomRoleSheet.current) {
                                            event.preventDefault();
                                            isOpeningCustomRoleSheet.current = false;
                                        }
                                    }}
                                >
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
                                            Custom role…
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
                            Approve domain
                        </Button>
                    </div>
                </CardContent>
            </Card>

            <CustomRoleSheet
                open={customRoleOpen}
                onOpenChange={setCustomRoleOpen}
                onCloseAutoFocus={(event) => {
                    // The "Custom role…" option that opened this sheet no longer exists, so focus would fall back to the page body.
                    event.preventDefault();
                    defaultRoleTriggerRef.current?.focus();
                }}
                permissions={permissions}
                name=""
                permissionKeys={[]}
                description="Create a role for everyone joining from this domain. It's saved on the Roles page and can be reused."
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
                open={confirmingPublic !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setConfirmingPublic(null);
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            This is a public email domain
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {confirmingPublic}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction onClick={() => submit(true)}>
                            Allow it anyway
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}
