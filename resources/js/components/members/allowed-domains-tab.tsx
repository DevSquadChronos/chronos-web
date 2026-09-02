import { useForm } from '@inertiajs/react';
import { Globe, Pencil, Plus, ShieldCheck, Trash2 } from 'lucide-react';
import { useState } from 'react';
import CustomRoleDialog from '@/components/custom-role-dialog';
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
    const [customRoleKey, setCustomRoleKey] = useState(0);
    const [customPermissionKeys, setCustomPermissionKeys] = useState<string[]>(
        [],
    );

    const form = useForm({
        domain: '',
        default_role: '',
        permissions: [] as string[],
        allow_public: false,
    });

    function openCustomRoleDialog() {
        setCustomRoleOpen(true);
        setCustomRoleKey((key) => key + 1);
    }

    function chooseRole(value: string) {
        form.setData('default_role', value);

        if (value === 'custom') {
            openCustomRoleDialog();
        } else {
            setCustomPermissionKeys([]);
            form.setData('permissions', []);
        }
    }

    function submit(allowPublic: boolean) {
        form.transform((data) => ({ ...data, allow_public: allowPublic }));

        form.post(store.url({ organization: organizationSlug }), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setCustomPermissionKeys([]);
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
                                    id="default_role"
                                    className="w-full"
                                    aria-invalid={!!form.errors.default_role}
                                >
                                    <SelectValue placeholder="Select a role…" />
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

                    {form.data.default_role === 'custom' && (
                        <div className="grid gap-2">
                            <div className="flex items-center justify-between gap-3 rounded-lg border bg-muted/30 p-3">
                                <div className="flex items-center gap-3">
                                    <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                                        <ShieldCheck className="size-4" />
                                    </span>
                                    {customPermissionKeys.length > 0 ? (
                                        <p className="text-sm font-medium">
                                            {customPermissionKeys.length}{' '}
                                            permission
                                            {customPermissionKeys.length === 1
                                                ? ''
                                                : 's'}{' '}
                                            selected
                                        </p>
                                    ) : (
                                        <p className="text-sm text-muted-foreground">
                                            No permissions configured yet.
                                        </p>
                                    )}
                                </div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={openCustomRoleDialog}
                                >
                                    {customPermissionKeys.length > 0 ? (
                                        <>
                                            <Pencil />
                                            Edit
                                        </>
                                    ) : (
                                        'Configure'
                                    )}
                                </Button>
                            </div>
                            <InputError message={form.errors.permissions} />
                        </div>
                    )}
                </CardContent>
            </Card>

            <CustomRoleDialog
                key={customRoleKey}
                open={customRoleOpen}
                onOpenChange={setCustomRoleOpen}
                permissions={permissions}
                permissionKeys={customPermissionKeys}
                description="Choose the permissions everyone joining from this domain gets. They apply only to this domain and aren't saved as a reusable role."
                onSave={(keys) => {
                    setCustomPermissionKeys(keys);
                    form.setData('permissions', keys);
                }}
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
