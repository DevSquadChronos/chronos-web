import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetBody,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import {
    getPermissionGroup,
    PERMISSION_GROUP_LABEL_KEYS,
    PERMISSION_GROUP_ORDER,
} from '@/lib/role-permission-groups';

type Permission = {
    key: string;
    label: string;
    description: string;
};

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly permissions: Permission[];
    readonly permissionKeys: string[];
    readonly name?: string;
    readonly description?: string;
    readonly onSave: (permissionKeys: string[], name?: string) => void;
    readonly errors?: Partial<Record<string, string>>;
    readonly processing?: boolean;
    readonly onCloseAutoFocus?: (event: Event) => void;
};

export default function CustomRoleSheet({
    open,
    onOpenChange,
    permissions,
    permissionKeys,
    name,
    description,
    onSave,
    errors,
    processing = false,
    onCloseAutoFocus,
}: Props) {
    const { t } = useTranslation();
    const isNamedRole = name !== undefined;
    const [draftName, setDraftName] = useState(name ?? '');
    const [draftPermissionKeys, setDraftPermissionKeys] =
        useState(permissionKeys);
    const [wasOpen, setWasOpen] = useState(open);
    const [nameError, setNameError] = useState<string | undefined>(undefined);

    if (open !== wasOpen) {
        setWasOpen(open);

        if (open) {
            setDraftName(name ?? '');
            setDraftPermissionKeys(permissionKeys);
            setNameError(undefined);
        }
    }

    const groupedPermissions = PERMISSION_GROUP_ORDER.map((group) => ({
        group,
        permissions: permissions.filter(
            (permission) => getPermissionGroup(permission.key) === group,
        ),
    })).filter(
        ({ permissions: groupPermissions }) => groupPermissions.length > 0,
    );

    function togglePermission(key: string, checked: boolean) {
        setDraftPermissionKeys((keys) =>
            checked ? [...keys, key] : keys.filter((k) => k !== key),
        );
    }

    function toggleGroup(groupKeys: string[], selectAll: boolean) {
        setDraftPermissionKeys((keys) =>
            selectAll
                ? [...keys, ...groupKeys.filter((key) => !keys.includes(key))]
                : keys.filter((key) => !groupKeys.includes(key)),
        );
    }

    function handleSave() {
        onSave(draftPermissionKeys, isNamedRole ? draftName : undefined);

        if (!isNamedRole) {
            onOpenChange(false);
        }
    }

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent
                className="flex w-full flex-col gap-0 p-0 sm:max-w-md"
                onCloseAutoFocus={onCloseAutoFocus}
            >
                <SheetHeader className="p-6">
                    <SheetTitle>
                        {isNamedRole
                            ? t('Create custom role')
                            : t('Custom permissions')}
                    </SheetTitle>
                    <SheetDescription>
                        {description ??
                            (isNamedRole
                                ? t(
                                      "Give it a name and choose the permissions it grants. It'll be saved as a reusable role for this organization.",
                                  )
                                : t(
                                      "Choose the permissions this person gets. They apply only to this invite and aren't saved as a reusable role.",
                                  ))}
                    </SheetDescription>
                </SheetHeader>

                <SheetBody>
                    {isNamedRole && (
                        <div className="grid gap-2">
                            <Label
                                htmlFor="custom_role_name"
                                className="text-slate-700 dark:text-slate-200"
                            >
                                {t('Role name')}
                            </Label>
                            <Input
                                id="custom_role_name"
                                maxLength={255}
                                placeholder={t('e.g. Manager, Team lead')}
                                value={draftName}
                                onChange={(event) => {
                                    setDraftName(event.target.value);

                                    if (nameError) {
                                        setNameError(undefined);
                                    }
                                }}
                                onBlur={() => {
                                    if (isNamedRole && !draftName.trim()) {
                                        setNameError(t('Name is required.'));
                                    }
                                }}
                                aria-invalid={Boolean(
                                    nameError ?? errors?.name,
                                )}
                                required
                            />
                            <InputError message={nameError ?? errors?.name} />
                        </div>
                    )}

                    {groupedPermissions.map(
                        ({ group, permissions: groupPermissions }) => {
                            const isDestructive = group === 'Destructive';
                            const groupKeys = groupPermissions.map(
                                (permission) => permission.key,
                            );
                            const isGroupFullySelected = groupKeys.every(
                                (key) => draftPermissionKeys.includes(key),
                            );

                            return (
                                <div
                                    key={group}
                                    className="flex flex-col gap-0.5"
                                >
                                    <div
                                        className={`flex items-baseline justify-between border-b pb-1.5 text-sm ${
                                            isDestructive
                                                ? 'border-destructive/30'
                                                : 'border-slate-200 dark:border-slate-700'
                                        }`}
                                    >
                                        <p
                                            className={`font-semibold uppercase ${
                                                isDestructive
                                                    ? 'text-destructive'
                                                    : 'text-slate-400'
                                            }`}
                                        >
                                            {t(
                                                PERMISSION_GROUP_LABEL_KEYS[
                                                    group
                                                ],
                                            )}{' '}
                                        </p>
                                        {groupKeys.length > 1 && (
                                            <Button
                                                type="button"
                                                variant="link"
                                                size="sm"
                                                className="h-auto p-0 text-sm"
                                                onClick={() =>
                                                    toggleGroup(
                                                        groupKeys,
                                                        !isGroupFullySelected,
                                                    )
                                                }
                                            >
                                                {t('Select all')}
                                            </Button>
                                        )}
                                    </div>

                                    {groupPermissions.map((permission) => {
                                        const checked =
                                            draftPermissionKeys.includes(
                                                permission.key,
                                            );

                                        return (
                                            <Label
                                                key={permission.key}
                                                htmlFor={`custom-role-permission-${permission.key}`}
                                                className="flex cursor-pointer items-center justify-between gap-4 border-b border-slate-200 py-3 font-normal last:border-b-0 dark:border-slate-700"
                                            >
                                                <span className="flex flex-col gap-0.5">
                                                    <span className="text-sm font-medium text-slate-900 dark:text-slate-50">
                                                        {permission.label}
                                                    </span>
                                                    <span className="text-sm text-slate-500 dark:text-slate-400">
                                                        {permission.description}
                                                    </span>
                                                </span>
                                                <Checkbox
                                                    id={`custom-role-permission-${permission.key}`}
                                                    checked={checked}
                                                    onCheckedChange={(value) =>
                                                        togglePermission(
                                                            permission.key,
                                                            value === true,
                                                        )
                                                    }
                                                />
                                            </Label>
                                        );
                                    })}
                                </div>
                            );
                        },
                    )}
                </SheetBody>

                <SheetFooter className="sm:justify-between">
                    <p className="hidden text-sm text-slate-500 sm:block dark:text-slate-400">
                        {t('{{count}} permissions selected', {
                            count: draftPermissionKeys.length,
                        })}
                    </p>
                    <div className="flex gap-3">
                        <Button
                            type="button"
                            variant="outline-neutral"
                            onClick={() => onOpenChange(false)}
                        >
                            {t('Cancel')}{' '}
                        </Button>
                        <Button
                            type="button"
                            onClick={handleSave}
                            disabled={
                                processing || (isNamedRole && !draftName.trim())
                            }
                        >
                            {processing && <Spinner />}
                            {isNamedRole ? t('Create role') : t('Save')}
                        </Button>
                    </div>
                </SheetFooter>
            </SheetContent>
        </Sheet>
    );
}
